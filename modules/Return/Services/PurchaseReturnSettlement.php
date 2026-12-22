<?php

declare(strict_types=1);

namespace Modules\\Return\\Services;

use Modules\\Return\\Support\\ReturnCreditMath as Money;
use RuntimeException;

/**
 * Settles posted purchase returns against uninvoiced GRNI quantities and
 * posted supplier invoices. Must run inside the caller's DB transaction.
 */
final class PurchaseReturnSettlement
{
    public function __construct(private $db)
    {
    }

    /**
     * @param list<array{id:int,goods_receipt_item_id:int,quantity:string,value:string}> $rows
     * @param array{organization_id:int,organization_unit_id:int} $tenant
     * @return array{grni:string,payable:string,receivable:string,tax:string}
     */
    public function settle(int $returnId, array $rows, int $userId, array $tenant): array
    {
        if ($returnId < 1 || $userId < 1 || $rows === []) {
            throw new RuntimeException('Data settlement retur pembelian tidak lengkap.');
        }

        $totals = ['grni' => '0.00', 'payable' => '0.00', 'receivable' => '0.00', 'tax' => '0.00'];
        $outstandingByInvoice = [];
        $byReceiptItem = [];

        foreach ($rows as $row) {
            $receiptItemId = (int) ($row['goods_receipt_item_id'] ?? 0);
            if ($receiptItemId < 1) {
                throw new RuntimeException('Referensi detail Goods Receipt pada retur tidak valid.');
            }
            $byReceiptItem[$receiptItemId][] = $row;
        }
        ksort($byReceiptItem);

        foreach ($byReceiptItem as $receiptItemId => $returnRows) {
            $state = $this->db->query(
                "SELECT gri.quantity_base,
                    (SELECT COALESCE(SUM(a.quantity_base_allocated), 0)
                       FROM purchase_invoice_receipt_allocations a
                       INNER JOIN purchase_invoice_items pii ON pii.id = a.purchase_invoice_item_id
                       INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                      WHERE a.goods_receipt_item_id = gri.id
                        AND a.organization_id = ? AND a.organization_unit_id = ?
                        AND pi.organization_id = ? AND pi.organization_unit_id = ?
                        AND pi.status <> 'void' AND pi.deleted_at IS NULL) AS billed_quantity,
                    (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base), 0)
                       FROM purchase_return_items pri
                       INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                      WHERE pri.goods_receipt_item_id = gri.id
                        AND pr.status = 'posted'
                        AND pr.organization_id = ? AND pr.organization_unit_id = ?
                        AND pr.id <> ?) AS returned_uninvoiced
                   FROM goods_receipt_items gri
                  WHERE gri.id = ?
                  FOR UPDATE",
                [
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $returnId, $receiptItemId,
                ]
            )->getRowArray();

            if (!$state) {
                throw new RuntimeException('Baris Goods Receipt retur tidak ditemukan.');
            }

            $freeUnbilled = bcsub(
                bcsub((string) $state['quantity_base'], (string) $state['billed_quantity'], 3),
                (string) $state['returned_uninvoiced'],
                3
            );
            if (bccomp($freeUnbilled, '0.000', 3) < 0) {
                $freeUnbilled = '0.000';
            }

            // Process each return line independently: the allocation table's
            // unique key is (purchase_return_item_id, purchase_invoice_id).
            foreach ($returnRows as $returnRow) {
                $returnItemId = (int) $returnRow['id'];
                $returnQuantity = (string) $returnRow['quantity'];
                $uninvoiced = Money::min($returnQuantity, $freeUnbilled, 3);
                $freeUnbilled = bcsub($freeUnbilled, $uninvoiced, 3);
                $invoicedQuantity = bcsub($returnQuantity, $uninvoiced, 3);

                $totals['grni'] = bcadd(
                    $totals['grni'],
                    Money::prorate((string) $returnRow['value'], $uninvoiced, $returnQuantity),
                    2
                );
                $this->db->table('purchase_return_items')
                    ->where('id', $returnItemId)
                    ->update(['uninvoiced_quantity_base' => $uninvoiced]);

                if (bccomp($invoicedQuantity, '0.000', 3) <= 0) {
                    continue;
                }

                $invoiceLines = $this->db->query(
                    "SELECT pii.id AS invoice_item_id,
                            pii.quantity_base,
                            pii.total_amount,
                            pii.tax_amount,
                            pii.purchase_invoice_id,
                            pira.quantity_base_allocated,
                            pi.total_amount AS invoice_total_amount,
                            pi.tax_amount AS invoice_header_tax,
                            pi.other_charges AS invoice_other_charges,
                            (SELECT COALESCE(SUM(pii2.total_amount), 0)
                               FROM purchase_invoice_items pii2
                              WHERE pii2.purchase_invoice_id = pi.id
                                AND pii2.voided_at IS NULL) AS invoice_line_totals
                       FROM purchase_invoice_receipt_allocations pira
                       INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                       INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                      WHERE pira.goods_receipt_item_id = ?
                        AND pira.organization_id = ? AND pira.organization_unit_id = ?
                        AND pi.organization_id = ? AND pi.organization_unit_id = ?
                        AND pi.status = 'posted' AND pi.deleted_at IS NULL
                        AND pii.voided_at IS NULL
                      ORDER BY pi.id ASC, pii.id ASC
                      FOR UPDATE",
                    [
                        $receiptItemId,
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                    ]
                )->getResultArray();

                $groupedLines = [];
                foreach ($invoiceLines as $line) {
                    $groupedLines[(int) $line['purchase_invoice_id']][] = $line;
                }

                $usedRows = $this->db->query(
                    'SELECT purchase_invoice_id, COALESCE(SUM(quantity_base_allocated), 0) AS quantity_used
                       FROM purchase_return_invoice_allocations
                      WHERE goods_receipt_item_id = ?
                        AND organization_id = ? AND organization_unit_id = ?
                      GROUP BY purchase_invoice_id
                      ORDER BY purchase_invoice_id',
                    [$receiptItemId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getResultArray();
                $usedByInvoice = [];
                foreach ($usedRows as $usedRow) {
                    $usedByInvoice[(int) $usedRow['purchase_invoice_id']] = (string) $usedRow['quantity_used'];
                }

                foreach ($groupedLines as $invoiceId => $lines) {
                    if (bccomp($invoicedQuantity, '0.000', 3) <= 0) {
                        break;
                    }

                    $invoiceQuantity = '0.000';
                    $invoiceCredit = '0.00';
                    $invoiceTax = '0.00';
                    $alreadyUsed = $usedByInvoice[$invoiceId] ?? '0.000';

                    foreach ($lines as $line) {
                        if (bccomp($invoicedQuantity, '0.000', 3) <= 0) {
                            break;
                        }

                        $allocated = (string) $line['quantity_base_allocated'];
                        $usedOnLine = Money::min($alreadyUsed, $allocated, 3);
                        $alreadyUsed = bcsub($alreadyUsed, $usedOnLine, 3);
                        $available = bcsub($allocated, $usedOnLine, 3);
                        if (bccomp($available, '0.000', 3) <= 0) {
                            continue;
                        }

                        $quantity = Money::min($invoicedQuantity, $available, 3);
                        $credit = Money::credit(
                            [
                                'quantity_base' => (string) $line['quantity_base'],
                                'total_amount' => (string) $line['total_amount'],
                                'tax_amount' => (string) $line['tax_amount'],
                            ],
                            [
                                'total_amount' => (string) $line['invoice_total_amount'],
                                'tax_amount' => (string) $line['invoice_header_tax'],
                                'other_charges' => (string) $line['invoice_other_charges'],
                            ],
                            (string) $line['invoice_line_totals'],
                            $quantity
                        );

                        $invoiceQuantity = bcadd($invoiceQuantity, $quantity, 3);
                        $invoiceCredit = bcadd($invoiceCredit, $credit['credit'], 2);
                        $invoiceTax = bcadd($invoiceTax, $credit['tax'], 2);
                        $invoicedQuantity = bcsub($invoicedQuantity, $quantity, 3);
                    }

                    if (bccomp($invoiceQuantity, '0.000', 3) <= 0) {
                        continue;
                    }

                    if (!isset($outstandingByInvoice[$invoiceId])) {
                        $balance = $this->db->query(
                            "SELECT GREATEST(
                                pi.total_amount
                                - (SELECT COALESCE(SUM(spa.allocated_amount), 0)
                                     FROM supplier_payment_allocations spa
                                    WHERE spa.purchase_invoice_id = pi.id
                                      AND spa.organization_id = ? AND spa.organization_unit_id = ?
                                      AND spa.voided_at IS NULL)
                                - (SELECT COALESCE(SUM(pra.credit_amount), 0)
                                     FROM purchase_return_invoice_allocations pra
                                    WHERE pra.purchase_invoice_id = pi.id
                                      AND pra.organization_id = ? AND pra.organization_unit_id = ?),
                                0) AS outstanding_amount
                               FROM purchase_invoices pi
                              WHERE pi.id = ? AND pi.organization_id = ? AND pi.organization_unit_id = ?",
                            [
                                $tenant['organization_id'], $tenant['organization_unit_id'],
                                $tenant['organization_id'], $tenant['organization_unit_id'],
                                $invoiceId, $tenant['organization_id'], $tenant['organization_unit_id'],
                            ]
                        )->getRowArray();
                        if (!$balance) {
                            throw new RuntimeException('Invoice supplier tidak ditemukan saat menghitung kredit retur.');
                        }
                        $outstandingByInvoice[$invoiceId] = (string) $balance['outstanding_amount'];
                    }

                    $applied = Money::min($invoiceCredit, $outstandingByInvoice[$invoiceId], 2);
                    $outstandingByInvoice[$invoiceId] = bcsub($outstandingByInvoice[$invoiceId], $applied, 2);
                    $totals['payable'] = bcadd($totals['payable'], $applied, 2);
                    $totals['receivable'] = bcadd(
                        $totals['receivable'],
                        bcsub($invoiceCredit, $applied, 2),
                        2
                    );
                    $totals['tax'] = bcadd($totals['tax'], $invoiceTax, 2);

                    $this->db->table('purchase_return_invoice_allocations')->insert([
                        'purchase_return_item_id' => $returnItemId,
                        'goods_receipt_item_id' => $receiptItemId,
                        'purchase_invoice_id' => $invoiceId,
                        'quantity_base_allocated' => $invoiceQuantity,
                        'credit_amount' => $invoiceCredit,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $usedByInvoice[$invoiceId] = bcadd(
                        $usedByInvoice[$invoiceId] ?? '0.000',
                        $invoiceQuantity,
                        3
                    );
                }

                if (bccomp($invoicedQuantity, '0.000', 3) > 0) {
                    throw new RuntimeException(
                        'Sebagian barang retur masih terkait invoice draft/verified atau alokasi invoice tidak konsisten. Posting atau void invoice tersebut terlebih dahulu.'
                    );
                }
            }
        }

        return $totals;
    }
}
