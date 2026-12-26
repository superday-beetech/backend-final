<?php

declare(strict_types=1);

namespace Modules\Procurement\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Services\OrganizationContextService;
use Modules\Accounting\Services\AccountingService;
use RuntimeException;
use Throwable;

/**
 * Supplier invoice and accounts-payable application service.
 * All writes are tenant-scoped and transactional. Quantities and money use BCMath.
 */
final class PurchaseInvoiceService
{
    private const QTY_SCALE = 3;
    private const MONEY_SCALE = 2;
    private const MAX_ITEMS = 200;

    private $db;
    private ?array $tenant = null;

    public function __construct()
    {
        $group = config(DatabaseConnect::class);
        $this->db = Database::connect($group->con);
    }

    public function currentUserId(): int
    {
        $id = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($id < 1) {
            throw DomainException::unauthorized('User tidak terautentikasi.');
        }
        return $id;
    }

    /** @return array{organization_id:int,organization_unit_id:int} */
    public function currentTenant(): array
    {
        if ($this->tenant !== null) {
            return $this->tenant;
        }
        $context = (new OrganizationContextService())->getCurrentContext($this->currentUserId());
        $org = (int) ($context['organization']['id'] ?? 0);
        $unit = (int) ($context['unit']['id'] ?? 0);
        if ($org < 1 || $unit < 1) {
            throw DomainException::forbidden('Konteks organisasi dan unit aktif wajib dipilih.');
        }
        return $this->tenant = ['organization_id' => $org, 'organization_unit_id' => $unit];
    }

    public function index(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $builder = $this->db->table('purchase_invoices pi')
            ->select("pi.*, s.name AS supplier_name,
                (SELECT COALESCE(SUM(spa.allocated_amount),0)
                    FROM supplier_payment_allocations spa
                    INNER JOIN supplier_payments sp
                        ON sp.id = spa.supplier_payment_id
                       AND sp.organization_id = spa.organization_id
                       AND sp.organization_unit_id = spa.organization_unit_id
                    WHERE spa.purchase_invoice_id = pi.id
                      AND spa.organization_id = pi.organization_id
                      AND spa.organization_unit_id = pi.organization_unit_id
                      AND spa.voided_at IS NULL
                      AND sp.status = 'posted') AS allocated_payment_amount,
                (SELECT COALESCE(SUM(pra.credit_amount),0)
                    FROM purchase_return_invoice_allocations pra
                    INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
                    INNER JOIN purchase_returns pr
                        ON pr.id = pri.purchase_return_id
                       AND pr.organization_id = pra.organization_id
                       AND pr.organization_unit_id = pra.organization_unit_id
                    WHERE pra.purchase_invoice_id = pi.id
                      AND pra.organization_id = pi.organization_id
                      AND pra.organization_unit_id = pi.organization_unit_id
                      AND pr.status = 'posted') AS return_credit_amount,
                GREATEST(pi.total_amount
                    - (SELECT COALESCE(SUM(spa2.allocated_amount),0)
                        FROM supplier_payment_allocations spa2
                        INNER JOIN supplier_payments sp2
                            ON sp2.id = spa2.supplier_payment_id
                           AND sp2.organization_id = spa2.organization_id
                           AND sp2.organization_unit_id = spa2.organization_unit_id
                        WHERE spa2.purchase_invoice_id = pi.id
                          AND spa2.organization_id = pi.organization_id
                          AND spa2.organization_unit_id = pi.organization_unit_id
                          AND spa2.voided_at IS NULL
                          AND sp2.status = 'posted')
                    - (SELECT COALESCE(SUM(pra2.credit_amount),0)
                        FROM purchase_return_invoice_allocations pra2
                        INNER JOIN purchase_return_items pri2 ON pri2.id = pra2.purchase_return_item_id
                        INNER JOIN purchase_returns pr2
                            ON pr2.id = pri2.purchase_return_id
                           AND pr2.organization_id = pra2.organization_id
                           AND pr2.organization_unit_id = pra2.organization_unit_id
                        WHERE pra2.purchase_invoice_id = pi.id
                          AND pra2.organization_id = pi.organization_id
                          AND pra2.organization_unit_id = pi.organization_unit_id
                          AND pr2.status = 'posted'), 0) AS outstanding_amount")
            ->join('suppliers s', 's.id = pi.supplier_id AND s.organization_id = pi.organization_id', 'inner', false)
            ->where('pi.organization_id', $tenant['organization_id'])
            ->where('pi.organization_unit_id', $tenant['organization_unit_id'])
            ->where('pi.deleted_at', null);
        if (!empty($filters['status'])) {
            $builder->where('pi.status', (string) $filters['status']);
        }
        if (!empty($filters['supplier_id'])) {
            $builder->where('pi.supplier_id', (int) $filters['supplier_id']);
        }
        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $builder->groupStart()->like('pi.invoice_number', $search)
                ->orLike('pi.supplier_invoice_number', $search)
                ->orLike('s.name', $search)->groupEnd();
        }
        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('pi.invoice_date', 'DESC')->orderBy('pi.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['items' => $items, 'pagination' => [
            'page' => $page, 'per_page' => $perPage, 'total' => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ]];
    }

    /**
     * Posted receipt lines that still have an unbilled quantity.
     * Draft and verified invoices reserve quantity; void invoices release it.
     * This endpoint is the source for the invoice-entry screen.
     */
    public function availableReceipts(?int $supplierId = null): array
    {
        $tenant = $this->currentTenant();
        $headers = $this->db->table('goods_receipts gr')
            ->select('gr.id, gr.receipt_number, gr.received_date, gr.supplier_id, gr.purchase_order_id, po.order_number, s.name AS supplier_name')
            ->join('purchase_orders po', 'po.id = gr.purchase_order_id', 'left')
            ->join('suppliers s', 's.id = gr.supplier_id', 'inner')
            ->where('gr.organization_id', $tenant['organization_id'])
            ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
            ->where('gr.status', 'posted');

        if ($supplierId !== null && $supplierId > 0) {
            $headers->where('gr.supplier_id', $supplierId);
        }

        $receipts = $headers->orderBy('gr.received_date', 'DESC')->orderBy('gr.id', 'DESC')
            ->limit(200)->get()->getResultArray();

        foreach ($receipts as &$receipt) {
            $receipt['items'] = $this->db->query(
                "SELECT gri.id AS goods_receipt_item_id, gri.purchase_order_item_id,
                        gri.product_id, gri.unit_id, gri.quantity_received,
                        gri.conversion_factor, gri.quantity_base, gri.unit_cost,
                        p.sku, p.name AS product_name, u.name AS unit_name,
                        COALESCE(SUM(CASE WHEN pi.status <> 'void' THEN pira.quantity_base_allocated ELSE 0 END), 0) AS billed_quantity_base,
                        COALESCE(SUM(CASE WHEN pi.status IN ('draft', 'verified') THEN pira.quantity_base_allocated ELSE 0 END), 0) AS pending_invoice_quantity_base,
                        COALESCE(SUM(CASE WHEN pi.status = 'posted' THEN pira.quantity_base_allocated ELSE 0 END), 0) AS posted_invoice_quantity_base,
                        COALESCE((
                            SELECT SUM(pri.quantity)
                            FROM purchase_return_items pri
                            INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                            WHERE pri.goods_receipt_item_id = gri.id
                              AND pr.status = 'posted'
                              AND pr.organization_id = ?
                              AND pr.organization_unit_id = ?
                        ), 0) AS returned_quantity_base,
                        GREATEST(
                            gri.quantity_base
                            - COALESCE(SUM(CASE WHEN pi.status <> 'void' THEN pira.quantity_base_allocated ELSE 0 END), 0)
                            - COALESCE((
                                SELECT SUM(COALESCE(pri.uninvoiced_quantity_base, 0))
                                FROM purchase_return_items pri
                                INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                                WHERE pri.goods_receipt_item_id = gri.id
                                  AND pr.status = 'posted'
                                  AND pr.organization_id = ?
                                  AND pr.organization_unit_id = ?
                            ), 0),
                            0
                        ) AS remaining_quantity_base
                 FROM goods_receipt_items gri
                 INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                 LEFT JOIN products p ON p.id = gri.product_id
                 LEFT JOIN units u ON u.id = gri.unit_id
                 LEFT JOIN purchase_invoice_receipt_allocations pira ON pira.goods_receipt_item_id = gri.id
                    AND pira.organization_id = ? AND pira.organization_unit_id = ?
                 LEFT JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                 LEFT JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                    AND pi.organization_id = ? AND pi.organization_unit_id = ?
                 WHERE gri.goods_receipt_id = ?
                   AND gr.organization_id = ? AND gr.organization_unit_id = ?
                   AND gr.status = 'posted'
                 GROUP BY gri.id, gri.purchase_order_item_id, gri.product_id, gri.unit_id,
                          gri.quantity_received, gri.conversion_factor, gri.quantity_base,
                          gri.unit_cost, p.sku, p.name, u.name
                 ORDER BY gri.id",
                [
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    (int) $receipt['id'], $tenant['organization_id'], $tenant['organization_unit_id'],
                ]
            )->getResultArray();
        }
        unset($receipt);

        return array_values(array_filter($receipts, static fn ($row) => !empty($row['items'])));
    }


    /**
     * Supplier invoices actually allocated to a Goods Receipt.
     * Tenant-scoped and deduplicated across receipt item allocations.
     */
    /**
     * Supplier invoices relevant to the active Goods Receipt.
     *
     * Results are limited to invoices from the receipt's originating PO whose
     * invoice lines reference PO items received on this GR, plus invoices
     * explicitly allocated to this GR. This intentionally is not a supplier-
     * wide or unit-wide invoice search.
     */
    public function invoicesForReceipt(int $receiptId, string $search = ''): array
    {
        $tenant = $this->currentTenant();
        $receipt = $this->db->table('goods_receipts')
            ->select('id, supplier_id, purchase_order_id, status')
            ->where('id', $receiptId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();
        if (!$receipt) {
            throw DomainException::notFound('Goods Receipt tidak ditemukan pada unit aktif.');
        }
        if (($receipt['status'] ?? '') !== 'posted') {
            throw DomainException::conflict('Pencarian invoice hanya tersedia untuk Goods Receipt yang sudah diposting.');
        }

        $sql = "SELECT pi.id, pi.invoice_number, pi.supplier_invoice_number,
                       pi.supplier_id, pi.invoice_date, pi.due_date, pi.status,
                       pi.total_amount, s.name AS supplier_name,
                       COALESCE(SUM(pira.quantity_base_allocated), 0) AS allocated_quantity_base,
                       COUNT(DISTINCT pii.id) AS relevant_item_count
                FROM purchase_invoices pi
                INNER JOIN suppliers s
                    ON s.id = pi.supplier_id AND s.organization_id = pi.organization_id
                INNER JOIN purchase_invoice_items pii
                    ON pii.purchase_invoice_id = pi.id
                INNER JOIN goods_receipts gr
                    ON gr.id = ?
                   AND gr.organization_id = ?
                   AND gr.organization_unit_id = ?
                INNER JOIN goods_receipt_items gri
                    ON gri.goods_receipt_id = gr.id
                   AND (
                       (gri.purchase_order_item_id IS NOT NULL
                        AND pii.purchase_order_item_id = gri.purchase_order_item_id)
                       OR EXISTS (
                           SELECT 1
                           FROM purchase_invoice_receipt_allocations linked
                           WHERE linked.purchase_invoice_item_id = pii.id
                             AND linked.goods_receipt_item_id = gri.id
                             AND linked.organization_id = pi.organization_id
                             AND linked.organization_unit_id = pi.organization_unit_id
                       )
                   )
                LEFT JOIN purchase_invoice_receipt_allocations pira
                    ON pira.purchase_invoice_item_id = pii.id
                   AND pira.goods_receipt_item_id = gri.id
                   AND pira.organization_id = pi.organization_id
                   AND pira.organization_unit_id = pi.organization_unit_id
                WHERE pi.organization_id = ?
                  AND pi.organization_unit_id = ?
                  AND pi.supplier_id = ?
                  AND pi.deleted_at IS NULL
                  AND pi.status <> 'void'
                  AND (
                      (gr.purchase_order_id IS NOT NULL
                       AND pi.purchase_order_id = gr.purchase_order_id)
                      OR EXISTS (
                          SELECT 1
                          FROM purchase_invoice_receipt_allocations linked_receipt
                          INNER JOIN purchase_invoice_items linked_item
                              ON linked_item.id = linked_receipt.purchase_invoice_item_id
                          WHERE linked_item.purchase_invoice_id = pi.id
                            AND linked_receipt.goods_receipt_item_id = gri.id
                            AND linked_receipt.organization_id = pi.organization_id
                            AND linked_receipt.organization_unit_id = pi.organization_unit_id
                      )
                  )";
        $params = [
            $receiptId, $tenant['organization_id'], $tenant['organization_unit_id'],
            $tenant['organization_id'], $tenant['organization_unit_id'], (int) $receipt['supplier_id'],
        ];
        $search = trim($search);
        if ($search !== '') {
            $sql .= " AND (pi.invoice_number LIKE ? OR pi.supplier_invoice_number LIKE ?)";
            $needle = '%' . $search . '%';
            $params[] = $needle;
            $params[] = $needle;
        }
        $sql .= " GROUP BY pi.id, pi.invoice_number, pi.supplier_invoice_number,
                           pi.supplier_id, pi.invoice_date, pi.due_date, pi.status,
                           pi.total_amount, s.name
                  ORDER BY pi.invoice_date DESC, pi.id DESC LIMIT 100";
        return $this->db->query($sql, $params)->getResultArray();
    }

    public function show(int $invoiceId): array
    {
        $tenant = $this->currentTenant();
        $invoice = $this->db->table('purchase_invoices pi')
            ->select('pi.*, s.name AS supplier_name, po.order_number')
            ->join('suppliers s', 's.id = pi.supplier_id AND s.organization_id = pi.organization_id', 'inner', false)
            ->join('purchase_orders po', 'po.id = pi.purchase_order_id', 'left')
            ->where('pi.id', $invoiceId)
            ->where('pi.organization_id', $tenant['organization_id'])
            ->where('pi.organization_unit_id', $tenant['organization_unit_id'])
            ->where('pi.deleted_at', null)->get()->getRowArray();
        if (!$invoice) {
            throw DomainException::notFound('Invoice pembelian tidak ditemukan.');
        }
        $invoice['items'] = $this->db->table('purchase_invoice_items pii')
            ->select('pii.*, p.sku, p.name AS product_name, u.name AS unit_name, coa.code AS account_code, coa.name AS account_name')
            ->join('products p', 'p.id = pii.product_id', 'left')
            ->join('units u', 'u.id = pii.unit_id', 'left')
            ->join('chart_of_accounts coa', 'coa.id = pii.account_id AND coa.organization_id = ' . (int) $tenant['organization_id'], 'left', false)
            ->where('pii.purchase_invoice_id', $invoiceId)->orderBy('pii.id')->get()->getResultArray();
        foreach ($invoice['items'] as &$line) {
            $line['receipt_allocations'] = $this->db->table('purchase_invoice_receipt_allocations pira')
                ->select('pira.*, gri.goods_receipt_id, gr.receipt_number, gr.status AS receipt_status')
                ->join('goods_receipt_items gri', 'gri.id = pira.goods_receipt_item_id')
                ->join('goods_receipts gr', 'gr.id = gri.goods_receipt_id')
                ->where('pira.purchase_invoice_item_id', (int) $line['id'])
                ->orderBy('pira.id')->get()->getResultArray();
        }
        unset($line);
        $paid = $this->db->table('supplier_payment_allocations spa')
            ->selectSum('spa.allocated_amount', 'paid_amount')
            ->join('supplier_payments sp', 'sp.id = spa.supplier_payment_id', 'inner')
            ->where('spa.purchase_invoice_id', $invoiceId)
            ->where('spa.organization_id', $tenant['organization_id'])
            ->where('spa.organization_unit_id', $tenant['organization_unit_id'])
            ->where('spa.voided_at', null)
            ->where('sp.status', 'posted')
            ->where('sp.organization_id', $tenant['organization_id'])
            ->where('sp.organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();
        $invoice['allocated_payment_amount'] = (string) ($paid['paid_amount'] ?? '0.00');
        $credit = $this->db->table('purchase_return_invoice_allocations')
            ->selectSum('credit_amount', 'return_credit_amount')
            ->where('purchase_invoice_id', $invoiceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();
        $invoice['return_credit_amount'] = (string) ($credit['return_credit_amount'] ?? '0.00');
        $invoice['outstanding_amount'] = bcsub(
            bcsub((string) $invoice['total_amount'], $invoice['allocated_payment_amount'], 2),
            $invoice['return_credit_amount'],
            2
        );
        if (bccomp($invoice['outstanding_amount'], '0.00', 2) < 0) {
            $invoice['outstanding_amount'] = '0.00';
        }
        return $invoice;
    }

    /** Create a draft invoice with explicit allocations to posted GR item rows. */
    public function create(array $data, int $userId): int
    {
        $tenant = $this->currentTenant();
        $supplierId = (int) ($data['supplier_id'] ?? 0);
        $source = (string) ($data['source_type'] ?? 'purchase_order');
        $poId = !empty($data['purchase_order_id']) ? (int) $data['purchase_order_id'] : null;
        $items = $data['items'] ?? null;
        if ($source === 'expense') {
            if ($supplierId < 1 || !is_array($items) || $items === [] || count($items) > self::MAX_ITEMS || $poId !== null) {
                throw DomainException::validation('Invoice biaya wajib memiliki supplier dan minimal satu baris beban, tanpa Purchase Order.');
            }
            return $this->createExpenseInvoice($data, $tenant, $supplierId, $items, $userId);
        }
        if ($supplierId < 1 || !in_array($source, ['purchase_order', 'direct'], true)
            || !is_array($items) || $items === [] || count($items) > self::MAX_ITEMS) {
            throw DomainException::validation('Supplier, sumber pembelian, dan minimal satu item invoice wajib diisi.');
        }
        if (($source === 'purchase_order') !== ($poId !== null)) {
            throw DomainException::validation('purchase_order_id wajib untuk invoice PO dan harus kosong untuk pembelian langsung.');
        }
        $invoiceDate = $this->date((string) ($data['invoice_date'] ?? ''));
        $dueDate = !empty($data['due_date']) ? $this->date((string) $data['due_date']) : null;

        return $this->transaction(function () use ($data, $tenant, $supplierId, $source, $poId, $items, $invoiceDate, $dueDate, $userId): int {
            $supplier = $this->db->query(
                'SELECT id, name, organization_id, is_active FROM suppliers WHERE id = ? FOR UPDATE',
                [$supplierId]
            )->getRowArray();
            if (!$supplier || (int) $supplier['organization_id'] !== $tenant['organization_id']) {
                throw DomainException::notFound('Supplier tidak ditemukan pada organisasi aktif.');
            }
            if ((int) $supplier['is_active'] !== 1) {
                throw DomainException::conflict('Supplier sedang tidak aktif.');
            }

            $po = null;
            $poItems = [];
            if ($poId !== null) {
                $po = $this->db->query(
                    'SELECT * FROM purchase_orders WHERE id = ? AND organization_id = ? AND organization_unit_id = ? AND deleted_at IS NULL FOR UPDATE',
                    [$poId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();
                if (!$po || (int) $po['supplier_id'] !== $supplierId) {
                    throw DomainException::conflict('Purchase Order tidak ditemukan pada unit aktif atau supplier tidak sesuai.');
                }
                if (!in_array($po['status'], ['approved', 'ordered', 'partial', 'received', 'completed'], true)) {
                    throw DomainException::conflict('Invoice tidak dapat dibuat dari PO yang belum disetujui.');
                }
                $poRows = $this->db->query(
                    'SELECT * FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id FOR UPDATE',
                    [$poId]
                )->getResultArray();
                foreach ($poRows as $row) {
                    $poItems[(int) $row['id']] = $row;
                }
            }

            $prepared = [];
            $allGrItemIds = [];
            $subtotal = '0.00';
            $lineTaxTotal = '0.00';
            foreach ($items as $i => $line) {
                if (!is_array($line)) {
                    throw DomainException::validation('Format item invoice tidak valid.');
                }
                $productId = (int) ($line['product_id'] ?? 0);
                $unitId = (int) ($line['unit_id'] ?? 0);
                $qty = $this->positiveDecimal($line['quantity'] ?? null, "Kuantitas item " . ($i + 1), 6);
                $factor = $this->positiveDecimal($line['conversion_factor'] ?? '1', "Konversi item " . ($i + 1), 6);
                $unitPrice = $this->nonNegativeMoney($line['unit_price'] ?? null, 'Harga satuan');
                $discount = $this->nonNegativeMoney($line['discount_amount'] ?? '0', 'Diskon item');
                $tax = $this->nonNegativeMoney($line['tax_amount'] ?? '0', 'Pajak item');
                if ($productId < 1 || $unitId < 1) {
                    throw DomainException::validation('Produk dan satuan item wajib diisi.');
                }
                if (($line['receipt_allocations'] ?? []) === []) {
                    $product = $this->db->query(
                        "SELECT p.id, p.organization_id, p.unit_id
                         FROM products p
                         WHERE p.id = ? AND (p.organization_id IS NULL OR p.organization_id = ?)
                           AND p.is_active = 1 AND p.deleted_at IS NULL
                         FOR UPDATE",
                        [$productId, $tenant['organization_id']]
                    )->getRowArray();
                    if (!$product) {
                        throw DomainException::validation('Produk invoice tidak aktif atau tidak tersedia pada organisasi aktif.');
                    }
                    $productUnit = $this->db->query(
                        "SELECT conversion_factor FROM product_units
                         WHERE product_id = ? AND unit_id = ? AND is_active = 1
                           AND (is_purchase_unit = 1 OR is_base = 1)
                         FOR UPDATE",
                        [$productId, $unitId]
                    )->getRowArray();
                    if (!$productUnit && (int) $product['unit_id'] !== $unitId) {
                        throw DomainException::validation('Satuan invoice tidak terdaftar pada produk yang dipilih.');
                    }
                    $expectedFactor = (string) ($productUnit['conversion_factor'] ?? '1.000000');
                    if (bccomp($factor, $expectedFactor, 6) !== 0) {
                        throw DomainException::validation('Faktor konversi invoice tidak sesuai dengan master satuan produk.');
                    }
                }
                $baseQty = bcmul($qty, $factor, 9);
                $baseQty = bcadd($baseQty, '0', 3);
                $lineGross = bcmul($qty, $unitPrice, 6);
                $lineSubtotal = bcsub($lineGross, $discount, 2);
                if (bccomp($lineSubtotal, '0', 2) < 0) {
                    throw DomainException::validation('Diskon item melebihi nilai bruto.');
                }
                $lineTotal = bcadd($lineSubtotal, $tax, 2);
                $subtotal = bcadd($subtotal, $lineSubtotal, 2);
                $lineTaxTotal = bcadd($lineTaxTotal, $tax, 2);

                $poItemId = !empty($line['purchase_order_item_id']) ? (int) $line['purchase_order_item_id'] : null;
                if ($poId !== null) {
                    $poItem = $poItemId ? ($poItems[$poItemId] ?? null) : null;
                    if (!$poItem || (int) $poItem['product_id'] !== $productId || (int) $poItem['unit_id'] !== $unitId) {
                        throw DomainException::validation('Setiap item invoice PO harus mengacu pada item PO dengan produk dan satuan yang sama.');
                    }
                } elseif ($poItemId !== null) {
                    throw DomainException::validation('Invoice langsung tidak boleh mengacu pada item PO.');
                }

                $allocations = $line['receipt_allocations'] ?? [];
                if (!is_array($allocations)) {
                    throw DomainException::validation('Format alokasi Goods Receipt tidak valid.');
                }
                $allocated = '0.000';
                $seenGrItems = [];
                foreach ($allocations as $allocation) {
                    $grItemId = (int) ($allocation['goods_receipt_item_id'] ?? 0);
                    $allocQty = $this->positiveDecimal($allocation['quantity_base_allocated'] ?? null, 'Kuantitas alokasi GR', 3);
                    if ($grItemId < 1) {
                        throw DomainException::validation('goods_receipt_item_id tidak valid.');
                    }
                    if (isset($seenGrItems[$grItemId])) {
                        throw DomainException::validation('Baris Goods Receipt tidak boleh diulang pada satu item invoice.');
                    }
                    $seenGrItems[$grItemId] = true;
                    $allGrItemIds[$grItemId] = $grItemId;
                    $allocated = bcadd($allocated, $allocQty, 3);
                }
                if ($allocations !== [] && bccomp($allocated, $baseQty, 3) !== 0) {
                    throw DomainException::validation('Total alokasi Goods Receipt harus sama dengan kuantitas dasar item invoice.');
                }
                $prepared[] = [
                    'product_id' => $productId, 'unit_id' => $unitId,
                    'purchase_order_item_id' => $poItemId,
                    'quantity' => $qty, 'conversion_factor' => $factor,
                    'unit_price' => $unitPrice, 'discount_amount' => $discount,
                    'tax_amount' => $tax, 'subtotal' => $lineSubtotal,
                    'total_amount' => $lineTotal, 'notes' => $line['notes'] ?? null,
                    'allocations' => $allocations,
                ];
            }

            // Global lock order: identify GR headers without locks, lock GR headers,
            // then lock their item rows in ascending ID order.
            $grItemRefs = [];
            if ($allGrItemIds !== []) {
                $ids = array_values($allGrItemIds);
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $grItemRefs = $this->db->query(
                    "SELECT id, goods_receipt_id FROM goods_receipt_items WHERE id IN ({$marks}) ORDER BY goods_receipt_id, id",
                    $ids
                )->getResultArray();
            }
            if (count($grItemRefs) !== count($allGrItemIds)) {
                throw DomainException::notFound('Salah satu baris Goods Receipt tidak ditemukan.');
            }
            $grIds = array_values(array_unique(array_map(static fn ($r) => (int) $r['goods_receipt_id'], $grItemRefs)));
            $grHeaders = $this->lockReceiptHeaders($grIds, $tenant);
            if (count($grHeaders) !== count($grIds)) {
                throw DomainException::notFound('Goods Receipt tidak ditemukan pada organisasi/unit aktif.');
            }
            $grItemRows = $this->lockReceiptItems(array_values($allGrItemIds), $tenant);
            if (count($grItemRows) !== count($allGrItemIds)) {
                throw DomainException::notFound('Baris Goods Receipt tidak ditemukan pada organisasi/unit aktif.');
            }
            $grById = [];
            foreach ($grHeaders as $gr) {
                $grById[(int) $gr['id']] = $gr;
            }
            $grItemById = [];
            foreach ($grItemRows as $row) {
                $grItemById[(int) $row['id']] = $row;
            }

            $requestedByGrItem = [];
            foreach ($prepared as $line) {
                foreach ($line['allocations'] as $allocation) {
                    $grItem = $grItemById[(int) $allocation['goods_receipt_item_id']];
                    $gr = $grById[(int) $grItem['goods_receipt_id']] ?? null;
                    if (!$gr || $gr['status'] !== 'posted' || (int) $gr['supplier_id'] !== $supplierId) {
                        throw DomainException::conflict('Alokasi invoice hanya boleh menggunakan Goods Receipt posted milik supplier yang sama.');
                    }
                    if ($poId !== null && (int) $gr['purchase_order_id'] !== $poId) {
                        throw DomainException::conflict('Goods Receipt tidak berasal dari Purchase Order invoice ini.');
                    }
                    if ((int) $grItem['product_id'] !== $line['product_id'] || (int) $grItem['unit_id'] !== $line['unit_id']) {
                        throw DomainException::validation('Produk/satuan invoice tidak cocok dengan baris Goods Receipt.');
                    }
                    if ($poId !== null && (int) ($grItem['purchase_order_item_id'] ?? 0) !== (int) $line['purchase_order_item_id']) {
                        throw DomainException::validation('Baris Goods Receipt tidak berasal dari item PO yang dipilih pada invoice.');
                    }
                    $grItemId = (int) $grItem['id'];
                    $requestedByGrItem[$grItemId] = bcadd(
                        $requestedByGrItem[$grItemId] ?? '0.000',
                        (string) $allocation['quantity_base_allocated'],
                        3
                    );
                }
            }
            foreach ($requestedByGrItem as $grItemId => $requestedQty) {
                $this->assertReceiptQuantityAvailable(
                    (int) $grItemId,
                    $requestedQty,
                    (string) $grItemById[(int) $grItemId]['quantity_base']
                );
            }

            $discountHeader = $this->nonNegativeMoney($data['discount_amount'] ?? '0', 'Diskon invoice');
            $taxHeader = $this->nonNegativeMoney($data['tax_amount'] ?? '0', 'Pajak invoice');
            $other = $this->nonNegativeMoney($data['other_charges'] ?? '0', 'Biaya tambahan');
            if (bccomp($discountHeader, $subtotal, 2) > 0) {
                throw DomainException::validation('Diskon invoice melebihi subtotal.');
            }
            $totalTax = bcadd($lineTaxTotal, $taxHeader, 2);
            $total = bcadd(bcsub(bcadd($subtotal, $totalTax, 2), $discountHeader, 2), $other, 2);
            if (bccomp($total, '0', 2) <= 0) {
                throw DomainException::validation('Total invoice harus lebih besar dari nol.');
            }

            $context = (new OrganizationContextService())->getCurrentContext($this->currentUserId());
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw DomainException::forbidden('Kode unit aktif belum tersedia.');
            }
            $invoiceNumber = service('DocumentNumberService')->next(
                'purchase_invoice',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

            $this->db->table('purchase_invoices')->insert([
                'invoice_number' => $invoiceNumber,
                'supplier_invoice_number' => $this->nullableString($data['supplier_invoice_number'] ?? null),
                'supplier_id' => $supplierId, 'source_type' => $source, 'purchase_order_id' => $poId,
                'invoice_date' => $invoiceDate, 'due_date' => $dueDate,
                'subtotal' => $subtotal, 'discount_amount' => $discountHeader,
                'tax_amount' => $taxHeader, 'other_charges' => $other, 'total_amount' => $total,
                'receipt_verification_status' => 'pending', 'status' => 'draft',
                'notes' => $this->nullableString($data['notes'] ?? null),
                'created_by' => $userId, 'updated_by' => $userId,
                'organization_id' => $tenant['organization_id'], 'organization_unit_id' => $tenant['organization_unit_id'],
                'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $invoiceId = (int) $this->db->insertID();
            if ($invoiceId < 1) {
                throw new RuntimeException('Gagal menyimpan header invoice pembelian.');
            }

            foreach ($prepared as $line) {
                $allocations = $line['allocations'];
                unset($line['allocations']);
                $line['purchase_invoice_id'] = $invoiceId;
                $line['created_at'] = date('Y-m-d H:i:s');
                $line['updated_at'] = date('Y-m-d H:i:s');
                $this->db->table('purchase_invoice_items')->insert($line);
                $lineId = (int) $this->db->insertID();
                if ($lineId < 1) {
                    throw new RuntimeException('Gagal menyimpan detail invoice pembelian.');
                }
                foreach ($allocations as $allocation) {
                    $this->db->table('purchase_invoice_receipt_allocations')->insert([
                        'purchase_invoice_item_id' => $lineId,
                        'goods_receipt_item_id' => (int) $allocation['goods_receipt_item_id'],
                        'quantity_base_allocated' => $allocation['quantity_base_allocated'],
                        'created_by' => $userId,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
            return $invoiceId;
        });
    }

    /** Create a non-stock expense invoice. It deliberately has no GR/PO allocations. */
    private function createExpenseInvoice(array $data, array $tenant, int $supplierId, array $items, int $userId): int
    {
        $invoiceDate = $this->date((string) ($data['invoice_date'] ?? ''));
        $dueDate = !empty($data['due_date']) ? $this->date((string) $data['due_date']) : null;
        $headerDiscount = $this->nonNegativeMoney($data['discount_amount'] ?? '0', 'Diskon invoice');
        $otherCharges = $this->nonNegativeMoney($data['other_charges'] ?? '0', 'Biaya tambahan');
        $headerTax = $this->nonNegativeMoney($data['tax_amount'] ?? '0', 'Pajak invoice');
        if (bccomp($headerDiscount, '0.00', 2) !== 0 || bccomp($otherCharges, '0.00', 2) !== 0) {
            throw DomainException::validation('Invoice biaya menggunakan nilai per baris; diskon header dan biaya tambahan terpisah belum didukung.');
        }

        return $this->transaction(function () use ($data, $tenant, $supplierId, $items, $userId, $invoiceDate, $dueDate, $headerTax): int {
            $supplier = $this->db->query(
                'SELECT id, name, organization_id, is_active FROM suppliers WHERE id = ? FOR UPDATE',
                [$supplierId]
            )->getRowArray();
            if (!$supplier || (int) $supplier['organization_id'] !== $tenant['organization_id']) {
                throw DomainException::notFound('Supplier tidak ditemukan pada organisasi aktif.');
            }
            if ((int) $supplier['is_active'] !== 1) {
                throw DomainException::conflict('Supplier sedang tidak aktif.');
            }

            $prepared = [];
            $subtotal = '0.00';
            $lineTax = '0.00';
            foreach ($items as $index => $line) {
                if (!is_array($line)) {
                    throw DomainException::validation('Format baris beban tidak valid.');
                }
                $accountId = (int) ($line['account_id'] ?? 0);
                $amount = $this->positiveDecimal($line['amount'] ?? $line['unit_price'] ?? null, 'Nominal baris beban', 2);
                $tax = $this->nonNegativeMoney($line['tax_amount'] ?? '0', 'Pajak baris');
                $description = trim((string) ($line['description'] ?? $line['notes'] ?? ''));
                if ($accountId < 1 || $description === '' || mb_strlen($description) > 500) {
                    throw DomainException::validation('Akun beban dan uraian wajib diisi pada setiap baris.');
                }
                $account = $this->db->query(
                    "SELECT id FROM chart_of_accounts
                     WHERE id = ? AND organization_id = ? AND account_type = 'expense'
                       AND is_active = 1 AND allow_posting = 1 FOR UPDATE",
                    [$accountId, $tenant['organization_id']]
                )->getRowArray();
                if (!$account) {
                    throw DomainException::validation('Akun baris harus akun beban aktif yang dapat diposting pada organisasi aktif.');
                }
                $subtotal = bcadd($subtotal, $amount, 2);
                $lineTax = bcadd($lineTax, $tax, 2);
                $prepared[] = [
                    'line_type' => 'expense', 'account_id' => $accountId,
                    'description' => $description, 'product_id' => null, 'unit_id' => null,
                    'quantity' => '1.000', 'conversion_factor' => '1.000000',
                    'unit_price' => $amount, 'discount_amount' => '0.00',
                    'tax_amount' => $tax, 'subtotal' => $amount,
                    'total_amount' => bcadd($amount, $tax, 2), 'notes' => $description,
                ];
            }
            $totalTax = bcadd($headerTax, $lineTax, 2);
            $total = bcadd($subtotal, $totalTax, 2);
            if (bccomp($total, '0.00', 2) <= 0) {
                throw DomainException::validation('Total invoice biaya harus lebih besar dari nol.');
            }

            $context = (new OrganizationContextService())->getCurrentContext($this->currentUserId());
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw DomainException::forbidden('Kode unit aktif belum tersedia.');
            }
            $invoiceNumber = service('DocumentNumberService')->next(
                'purchase_invoice', $locationCode, $tenant['organization_id'], $tenant['organization_unit_id']
            );
            $this->db->table('purchase_invoices')->insert([
                'invoice_number' => $invoiceNumber,
                'supplier_invoice_number' => $this->nullableString($data['supplier_invoice_number'] ?? null),
                'supplier_id' => $supplierId, 'source_type' => 'expense', 'purchase_order_id' => null,
                'invoice_date' => $invoiceDate, 'due_date' => $dueDate,
                'subtotal' => $subtotal, 'discount_amount' => '0.00',
                'tax_amount' => $headerTax, 'other_charges' => '0.00', 'total_amount' => $total,
                'receipt_verification_status' => 'pending', 'status' => 'draft',
                'notes' => $this->nullableString($data['notes'] ?? null),
                'created_by' => $userId, 'updated_by' => $userId,
                'organization_id' => $tenant['organization_id'], 'organization_unit_id' => $tenant['organization_unit_id'],
                'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $invoiceId = (int) $this->db->insertID();
            if ($invoiceId < 1) {
                throw new RuntimeException('Gagal menyimpan header invoice biaya.');
            }
            foreach ($prepared as $line) {
                $line['purchase_invoice_id'] = $invoiceId;
                $line['created_at'] = date('Y-m-d H:i:s');
                $line['updated_at'] = date('Y-m-d H:i:s');
                $this->db->table('purchase_invoice_items')->insert($line);
            }
            return $invoiceId;
        });
    }

    /**
     * Attach a manually entered inventory invoice draft to one or more posted GRs.
     * The operation locks GR headers/items in deterministic order and reserves the
     * remaining quantities inside the same transaction.
     *
     * @param array<int,array<string,mixed>> $items
     */
    public function linkReceipts(int $invoiceId, array $items, int $userId): void
    {
        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw DomainException::validation('Pemetaan item invoice ke Goods Receipt wajib diisi.');
        }
        $this->transaction(function () use ($invoiceId, $items, $userId): void {
            $tenant = $this->currentTenant();
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if ($invoice['status'] !== 'draft' || !in_array($invoice['source_type'], ['purchase_order', 'direct'], true)) {
                throw DomainException::conflict('Hanya invoice barang draft yang dapat dihubungkan ke Goods Receipt.');
            }

            $invoiceLines = $this->db->query(
                'SELECT * FROM purchase_invoice_items WHERE purchase_invoice_id = ? ORDER BY id FOR UPDATE',
                [$invoiceId]
            )->getResultArray();
            if ($invoiceLines === []) {
                throw DomainException::conflict('Invoice tidak memiliki baris barang.');
            }
            $existing = (int) $this->db->table('purchase_invoice_receipt_allocations pira')
                ->join('purchase_invoice_items pii', 'pii.id = pira.purchase_invoice_item_id')
                ->where('pii.purchase_invoice_id', $invoiceId)->countAllResults();
            if ($existing > 0) {
                throw DomainException::conflict('Invoice sudah memiliki alokasi GR. Hapus/perbaiki alokasi melalui proses khusus sebelum menghubungkan ulang.');
            }

            $lineById = [];
            foreach ($invoiceLines as $line) {
                if (($line['line_type'] ?? 'inventory') !== 'inventory' || empty($line['product_id']) || empty($line['unit_id'])) {
                    throw DomainException::conflict('Invoice barang hanya boleh berisi baris persediaan.');
                }
                $lineById[(int) $line['id']] = $line;
            }

            $prepared = [];
            $allGrItemIds = [];
            $seenInvoiceLines = [];
            foreach ($items as $mapping) {
                if (!is_array($mapping)) {
                    throw DomainException::validation('Format pemetaan item invoice tidak valid.');
                }
                $lineId = (int) ($mapping['purchase_invoice_item_id'] ?? 0);
                if (!isset($lineById[$lineId]) || isset($seenInvoiceLines[$lineId])) {
                    throw DomainException::validation('Setiap baris invoice harus dipetakan tepat satu kali.');
                }
                $seenInvoiceLines[$lineId] = true;
                $allocations = $mapping['receipt_allocations'] ?? null;
                if (!is_array($allocations) || $allocations === []) {
                    throw DomainException::validation('Setiap baris barang harus memiliki alokasi Goods Receipt.');
                }
                $totalAllocated = '0.000';
                $lineSeen = [];
                foreach ($allocations as $allocation) {
                    $grItemId = (int) ($allocation['goods_receipt_item_id'] ?? 0);
                    $qty = $this->positiveDecimal($allocation['quantity_base_allocated'] ?? null, 'Kuantitas alokasi GR', 3);
                    if ($grItemId < 1 || isset($lineSeen[$grItemId])) {
                        throw DomainException::validation('Baris GR tidak valid atau berulang pada satu baris invoice.');
                    }
                    $lineSeen[$grItemId] = true;
                    $allGrItemIds[$grItemId] = $grItemId;
                    $totalAllocated = bcadd($totalAllocated, $qty, 3);
                    $prepared[] = [
                        'purchase_invoice_item_id' => $lineId,
                        'goods_receipt_item_id' => $grItemId,
                        'quantity_base_allocated' => $qty,
                    ];
                }
                if (bccomp($totalAllocated, (string) $lineById[$lineId]['quantity_base'], 3) !== 0) {
                    throw DomainException::validation('Total alokasi GR harus sama dengan kuantitas dasar baris invoice.');
                }
            }
            if (count($seenInvoiceLines) !== count($lineById)) {
                throw DomainException::validation('Semua baris invoice barang harus dihubungkan ke Goods Receipt.');
            }

            $ids = array_values($allGrItemIds);
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $refs = $this->db->query(
                "SELECT id, goods_receipt_id FROM goods_receipt_items WHERE id IN ({$marks}) ORDER BY goods_receipt_id, id",
                $ids
            )->getResultArray();
            if (count($refs) !== count($allGrItemIds)) {
                throw DomainException::notFound('Salah satu baris Goods Receipt tidak ditemukan.');
            }
            $grIds = array_values(array_unique(array_map(static fn ($row) => (int) $row['goods_receipt_id'], $refs)));
            $grHeaders = $this->lockReceiptHeaders($grIds, $tenant);
            if (count($grHeaders) !== count($grIds)) {
                throw DomainException::notFound('Goods Receipt tidak ditemukan pada organisasi/unit aktif.');
            }
            $grItems = $this->lockReceiptItems($ids, $tenant);
            if (count($grItems) !== count($ids)) {
                throw DomainException::notFound('Baris Goods Receipt tidak ditemukan pada organisasi/unit aktif.');
            }
            $grById = [];
            foreach ($grHeaders as $gr) $grById[(int) $gr['id']] = $gr;
            $grItemById = [];
            foreach ($grItems as $grItem) $grItemById[(int) $grItem['id']] = $grItem;

            $requested = [];
            foreach ($prepared as $allocation) {
                $line = $lineById[(int) $allocation['purchase_invoice_item_id']];
                $grItem = $grItemById[(int) $allocation['goods_receipt_item_id']];
                $gr = $grById[(int) $grItem['goods_receipt_id']] ?? null;
                if (!$gr || $gr['status'] !== 'posted' || (int) $gr['supplier_id'] !== (int) $invoice['supplier_id']) {
                    throw DomainException::conflict('GR harus berstatus posted dan berasal dari supplier invoice yang sama.');
                }
                if (!empty($invoice['purchase_order_id']) && (int) $gr['purchase_order_id'] !== (int) $invoice['purchase_order_id']) {
                    throw DomainException::conflict('GR tidak berasal dari Purchase Order invoice ini.');
                }
                if ((int) $grItem['product_id'] !== (int) $line['product_id'] || (int) $grItem['unit_id'] !== (int) $line['unit_id']) {
                    throw DomainException::validation('Produk dan satuan GR tidak cocok dengan baris invoice.');
                }
                $grItemId = (int) $grItem['id'];
                $requested[$grItemId] = bcadd($requested[$grItemId] ?? '0.000', (string) $allocation['quantity_base_allocated'], 3);
            }
            foreach ($requested as $grItemId => $qty) {
                $this->assertReceiptQuantityAvailable((int) $grItemId, $qty, (string) $grItemById[(int) $grItemId]['quantity_base']);
            }
            foreach ($prepared as $allocation) {
                $this->db->table('purchase_invoice_receipt_allocations')->insert([
                    ...$allocation,
                    'created_by' => $userId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->db->table('purchase_invoices')->where('id', $invoiceId)->update([
                'updated_by' => $userId, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        });
    }

    public function verify(int $invoiceId, int $userId): void
    {
        $this->transaction(function () use ($invoiceId, $userId): void {
            $tenant = $this->currentTenant();
            $invoice = $this->findInvoice($invoiceId, $tenant);
            if ($invoice['status'] !== 'draft') {
                throw DomainException::conflict('Hanya invoice draft yang dapat diverifikasi.');
            }
            $supplierInvoiceNumber = trim((string) ($invoice['supplier_invoice_number'] ?? ''));
            if ($supplierInvoiceNumber === '') {
                throw DomainException::validation('Nomor invoice asli dari supplier wajib diisi sebelum verifikasi.');
            }
            // Serialize verification per supplier so two users cannot verify
            // the same external invoice number concurrently.
            $this->db->query(
                'SELECT id FROM suppliers WHERE id = ? AND organization_id = ? FOR UPDATE',
                [(int) $invoice['supplier_id'], $tenant['organization_id']]
            )->getRowArray();
            $duplicate = $this->db->query(
                'SELECT id FROM purchase_invoices
                 WHERE supplier_id = ? AND organization_id = ?
                   AND LOWER(TRIM(supplier_invoice_number)) = LOWER(TRIM(?))
                   AND id <> ? AND deleted_at IS NULL
                 ORDER BY id ASC LIMIT 1 FOR UPDATE',
                [(int) $invoice['supplier_id'], $tenant['organization_id'], $supplierInvoiceNumber, $invoiceId]
            )->getRowArray();
            if ($duplicate) {
                throw DomainException::conflict(
                    'Nomor invoice supplier sudah digunakan pada invoice pembelian #' . (int) $duplicate['id'] . '.'
                );
            }
            $this->lockInvoiceDependencies($invoice, $tenant);
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if ($invoice['status'] !== 'draft') {
                throw DomainException::conflict('Invoice draft telah berubah oleh proses lain.');
            }
            if (($invoice['source_type'] ?? '') === 'expense') {
                $allocationCount = (int) $this->db->table('purchase_invoice_receipt_allocations pira')
                    ->join('purchase_invoice_items pii', 'pii.id = pira.purchase_invoice_item_id')
                    ->where('pii.purchase_invoice_id', $invoiceId)->countAllResults();
                if ($allocationCount > 0) {
                    throw DomainException::conflict('Invoice biaya tidak boleh memiliki alokasi Goods Receipt.');
                }
            } else {
                $this->assertInvoiceAllocationsComplete($invoiceId, $tenant);
            }

            $this->db->table('purchase_invoices')->where('id', $invoiceId)->update([
                'receipt_verification_status' => 'verified', 'verified_by' => $userId,
                'verified_at' => date('Y-m-d H:i:s'), 'status' => 'verified',
                'updated_by' => $userId, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        });
    }

    public function post(int $invoiceId, int $userId): void
    {
        $this->transaction(function () use ($invoiceId, $userId): void {
            $tenant = $this->currentTenant();
            $invoice = $this->findInvoice($invoiceId, $tenant);
            if ($invoice['status'] !== 'verified' || $invoice['receipt_verification_status'] !== 'verified') {
                throw DomainException::conflict('Invoice harus diverifikasi sebelum diposting.');
            }
            $this->lockInvoiceDependencies($invoice, $tenant);
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if ($invoice['status'] !== 'verified' || $invoice['receipt_verification_status'] !== 'verified') {
                throw DomainException::conflict('Status invoice berubah sebelum posting.');
            }
            if (($invoice['source_type'] ?? '') === 'expense') {
                $expenseLines = $this->db->table('purchase_invoice_items')
                    ->where('purchase_invoice_id', $invoiceId)->orderBy('id')->get()->getResultArray();
                if ($expenseLines === []) {
                    throw DomainException::conflict('Invoice biaya tidak memiliki baris beban.');
                }
                $allocationCount = (int) $this->db->table('purchase_invoice_receipt_allocations pira')
                    ->join('purchase_invoice_items pii', 'pii.id = pira.purchase_invoice_item_id')
                    ->where('pii.purchase_invoice_id', $invoiceId)->countAllResults();
                if ($allocationCount > 0) {
                    throw DomainException::conflict('Invoice biaya tidak boleh memiliki alokasi Goods Receipt.');
                }
                $lineTaxRow = $this->db->query(
                    'SELECT COALESCE(SUM(tax_amount), 0) AS total_line_tax FROM purchase_invoice_items WHERE purchase_invoice_id = ?',
                    [$invoiceId]
                )->getRowArray();
                $totalTaxAmount = bcadd((string) $invoice['tax_amount'], (string) ($lineTaxRow['total_line_tax'] ?? '0'), 2);
                (new AccountingService($this->db))->postExpensePurchaseInvoice(
                    $invoiceId, (string) $invoice['invoice_number'], (string) $invoice['invoice_date'],
                    (int) $invoice['supplier_id'], $expenseLines, (string) $invoice['subtotal'],
                    $totalTaxAmount, (string) $invoice['total_amount'], $userId, $tenant
                );
                $this->db->table('purchase_invoices')->where('id', $invoiceId)->update([
                    'status' => 'posted', 'posted_by' => $userId, 'posted_at' => date('Y-m-d H:i:s'),
                    'updated_by' => $userId, 'updated_at' => date('Y-m-d H:i:s'),
                ]);
                return;
            }
            $this->assertInvoiceAllocationsComplete($invoiceId, $tenant);

            // Derive the GRNI amount from the exact receipt quantities allocated
            // to this invoice, using the receipt's base-unit cost.
            $allocationRows = $this->db->query(
                'SELECT pia.quantity_base_allocated, gri.unit_cost, gri.conversion_factor
                 FROM purchase_invoice_receipt_allocations pia
                 INNER JOIN purchase_invoice_items pii ON pii.id = pia.purchase_invoice_item_id
                 INNER JOIN goods_receipt_items gri ON gri.id = pia.goods_receipt_item_id
                 WHERE pii.purchase_invoice_id = ?
                   AND pia.organization_id = ?
                   AND pia.organization_unit_id = ?
                 ORDER BY pia.id ASC',
                [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getResultArray();

            $grniAmount = '0.00000000';
            foreach ($allocationRows as $allocation) {
                $factor = bcadd((string) $allocation['conversion_factor'], '0', 8);
                if (bccomp($factor, '0', 8) <= 0) {
                    throw DomainException::conflict('Faktor konversi Goods Receipt tidak valid untuk akuntansi.');
                }

                $baseUnitCost = bcdiv((string) $allocation['unit_cost'], $factor, 8);
                $allocatedValue = bcmul((string) $allocation['quantity_base_allocated'], $baseUnitCost, 8);
                $grniAmount = bcadd($grniAmount, $allocatedValue, 8);
            }

            // purchase_invoice_items is scoped through its parent invoice;
            // the detail table intentionally has no organization columns.
            $lineTaxRow = $this->db->query(
                'SELECT COALESCE(SUM(tax_amount), 0) AS total_line_tax
                 FROM purchase_invoice_items
                 WHERE purchase_invoice_id = ?',
                [$invoiceId]
            )->getRowArray();
            $totalTaxAmount = bcadd(
                (string) $invoice['tax_amount'],
                (string) ($lineTaxRow['total_line_tax'] ?? '0'),
                2
            );

            (new AccountingService($this->db))->postPurchaseInvoice(
                $invoiceId,
                (string) $invoice['invoice_number'],
                (string) $invoice['invoice_date'],
                (int) $invoice['supplier_id'],
                (string) $invoice['subtotal'],
                (string) $invoice['discount_amount'],
                $totalTaxAmount,
                (string) $invoice['other_charges'],
                (string) $invoice['total_amount'],
                $grniAmount,
                $userId,
                $tenant
            );
            $this->db->table('purchase_invoices')->where('id', $invoiceId)->update([
                'status' => 'posted', 'posted_by' => $userId, 'posted_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userId, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        });
    }

    public function void(int $invoiceId, int $userId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw DomainException::validation('Alasan void wajib diisi (maksimal 500 karakter).');
        }
        $this->transaction(function () use ($invoiceId, $userId, $reason): void {
            $tenant = $this->currentTenant();

            // Lock the invoice first. Payment allocation also locks this row,
            // so a concurrent payment either commits before these checks or
            // observes the void status and is rejected.
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if ($invoice['status'] === 'void') {
                throw DomainException::conflict('Invoice sudah void.');
            }

            $this->lockInvoiceDependencies($invoice, $tenant);
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if ($invoice['status'] === 'void') {
                throw DomainException::conflict('Invoice sudah void.');
            }

            $returnCreditCount = (int) $this->db->table('purchase_return_invoice_allocations')
                ->where('purchase_invoice_id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->countAllResults();
            if ($returnCreditCount > 0) {
                throw DomainException::conflict('Invoice yang sudah menerima alokasi kredit retur tidak dapat di-void. Selesaikan pembatalan kredit retur terlebih dahulu.');
            }

            $activePaymentAllocations = (int) $this->db->table('supplier_payment_allocations')
                ->where('purchase_invoice_id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('voided_at', null)
                ->countAllResults();
            if ($activePaymentAllocations > 0) {
                throw DomainException::conflict('Invoice yang masih memiliki alokasi pembayaran aktif tidak dapat di-void. Batalkan pembayaran melalui proses pembalikan pembayaran terlebih dahulu.');
            }

            (new AccountingService($this->db))->reversePurchaseInvoice(
                $invoiceId,
                (string) $invoice['invoice_number'],
                $userId,
                $tenant
            );

            $updated = $this->db->table('purchase_invoices')
                ->where('id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', $invoice['status'])
                ->update([
                    'status' => 'void',
                    'void_reason' => $reason,
                    'updated_by' => $userId,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            if ($updated === false || $this->db->affectedRows() !== 1) {
                throw DomainException::conflict('Invoice berubah saat proses pembatalan. Muat ulang dan coba kembali.');
            }
        });
    }

    public function allocatePayment(int $invoiceId, array $data, int $userId): int
    {
        $paymentId = (int) ($data['supplier_payment_id'] ?? 0);
        $amount = $this->positiveDecimal($data['allocated_amount'] ?? null, 'Nominal alokasi pembayaran', 2);
        $date = $this->date((string) ($data['allocation_date'] ?? date('Y-m-d')));
        if ($paymentId < 1) {
            throw DomainException::validation('supplier_payment_id wajib diisi.');
        }
        return $this->transaction(function () use ($invoiceId, $paymentId, $amount, $date, $data, $userId): int {
            $tenant = $this->currentTenant();
            // Payment and invoice rows are locked before aggregate checks to serialize competing allocations.
            $payment = $this->db->query(
                'SELECT * FROM supplier_payments WHERE id = ? AND organization_id = ? AND organization_unit_id = ? FOR UPDATE',
                [$paymentId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            $invoice = $this->findInvoice($invoiceId, $tenant, true);
            if (!$payment || !$invoice) {
                throw DomainException::notFound('Pembayaran supplier atau invoice tidak ditemukan pada unit aktif.');
            }
            if (($payment['status'] ?? 'posted') !== 'posted') {
                throw DomainException::conflict('Pembayaran supplier sudah dibatalkan dan tidak dapat dialokasikan.');
            }
            if ($invoice['status'] !== 'posted') {
                throw DomainException::conflict('Pembayaran hanya dapat dialokasikan ke invoice posted.');
            }
            if ((int) $payment['supplier_id'] !== (int) $invoice['supplier_id']) {
                throw DomainException::conflict('Supplier pembayaran tidak sama dengan supplier invoice.');
            }
            $paymentUsed = $this->db->query(
                'SELECT COALESCE(SUM(allocated_amount),0) AS total
                 FROM supplier_payment_allocations
                 WHERE supplier_payment_id = ? AND organization_id = ? AND organization_unit_id = ?
                   AND voided_at IS NULL',
                [$paymentId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            $invoiceUsed = $this->db->query(
                "SELECT COALESCE(SUM(spa.allocated_amount),0) AS total
                 FROM supplier_payment_allocations spa
                 INNER JOIN supplier_payments sp
                    ON sp.id = spa.supplier_payment_id
                   AND sp.organization_id = spa.organization_id
                   AND sp.organization_unit_id = spa.organization_unit_id
                 WHERE spa.purchase_invoice_id = ?
                   AND spa.organization_id = ?
                   AND spa.organization_unit_id = ?
                   AND spa.voided_at IS NULL
                   AND sp.status = 'posted'",
                [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            $paymentRemaining = bcsub((string) $payment['amount'], (string) $paymentUsed['total'], 2);
            $returnCreditRow = $this->db->query(
                "SELECT COALESCE(SUM(pra.credit_amount), 0) AS total
                 FROM purchase_return_invoice_allocations pra
                 INNER JOIN purchase_return_items pri
                    ON pri.id = pra.purchase_return_item_id
                 INNER JOIN purchase_returns pr
                    ON pr.id = pri.purchase_return_id
                   AND pr.organization_id = pra.organization_id
                   AND pr.organization_unit_id = pra.organization_unit_id
                 WHERE pra.purchase_invoice_id = ?
                   AND pra.organization_id = ?
                   AND pra.organization_unit_id = ?
                   AND pr.status = 'posted'",
                [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            $invoiceRemaining = bcsub(
                bcsub((string) $invoice['total_amount'], (string) $invoiceUsed['total'], 2),
                (string) ($returnCreditRow['total'] ?? '0.00'),
                2
            );
            if (bccomp($amount, $paymentRemaining, 2) > 0) {
                throw DomainException::conflict('Alokasi melebihi sisa pembayaran supplier.');
            }
            if (bccomp($amount, $invoiceRemaining, 2) > 0) {
                throw DomainException::conflict('Alokasi melebihi sisa utang invoice.');
            }
            $existingAllocation = $this->db->table('supplier_payment_allocations')
                ->where('supplier_payment_id', $paymentId)
                ->where('purchase_invoice_id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('voided_at', null)
                ->get()->getRowArray();
            $accounting = new AccountingService($this->db);
            $paymentJournalExists = $this->db->table('journal_entries')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('source_type', 'supplier_payment')
                ->where('source_id', $paymentId)
                ->where('journal_code', 'supplier_payment_post')
                ->countAllResults() > 0;
            $invoiceJournalExists = $this->db->table('journal_entries')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('source_type', 'purchase_invoice')
                ->where('source_id', $invoiceId)
                ->where('journal_code', 'purchase_invoice_post')
                ->countAllResults() > 0;

            if (!$paymentJournalExists || !$invoiceJournalExists) {
                throw DomainException::conflict(
                    'Jurnal pembayaran atau invoice belum tersedia. Jalankan Sinkronkan Transaksi Lama pada modul Accounting terlebih dahulu.'
                );
            }

            if ($existingAllocation) {
                $allocationId = (int) $existingAllocation['id'];
                $newAllocatedAmount = bcadd((string) $existingAllocation['allocated_amount'], $amount, 2);
                $this->db->table('supplier_payment_allocations')->where('id', $allocationId)->update([
                    'allocated_amount' => $newAllocatedAmount,
                    'allocation_date' => $date,
                    'notes' => $this->nullableString($data['notes'] ?? null),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $this->db->table('supplier_payment_allocations')->insert([
                    'supplier_payment_id' => $paymentId, 'purchase_invoice_id' => $invoiceId,
                    'allocated_amount' => $amount, 'allocation_date' => $date,
                    'notes' => $this->nullableString($data['notes'] ?? null), 'created_by' => $userId,
                    'organization_id' => $tenant['organization_id'], 'organization_unit_id' => $tenant['organization_unit_id'],
                    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $allocationId = (int) $this->db->insertID();
                $newAllocatedAmount = $amount;
            }

            if ($allocationId < 1 || $this->db->transStatus() === false) {
                throw new RuntimeException('Gagal menyimpan alokasi pembayaran supplier.');
            }

            $accounting->postSupplierPaymentAllocation(
                $allocationId,
                (string) $payment['payment_number'],
                $date,
                (int) $payment['supplier_id'],
                $amount,
                $newAllocatedAmount,
                $userId,
                $tenant
            );

            return $allocationId;
        });
    }

    /** Existing supplier payments that still have an unallocated balance. */
    public function availablePayments(int $supplierId): array
    {
        $tenant = $this->currentTenant();
        $supplier = $this->db->table('suppliers')
            ->where('id', $supplierId)
            ->where('organization_id', $tenant['organization_id'])
            ->get()->getRowArray();
        if (!$supplier) {
            throw DomainException::notFound('Supplier tidak ditemukan pada organisasi aktif.');
        }

        return $this->db->query(
            "SELECT sp.id, sp.payment_number, sp.supplier_id, sp.payment_date,
                    sp.amount, sp.payment_method, sp.reference_number,
                    COALESCE(SUM(spa.allocated_amount), 0) AS allocated_amount,
                    GREATEST(sp.amount - COALESCE(SUM(spa.allocated_amount), 0), 0) AS remaining_amount
             FROM supplier_payments sp
             LEFT JOIN supplier_payment_allocations spa
                ON spa.supplier_payment_id = sp.id
                AND spa.organization_id = ? AND spa.organization_unit_id = ?
                AND spa.voided_at IS NULL
             WHERE sp.supplier_id = ?
               AND sp.organization_id = ? AND sp.organization_unit_id = ?
               AND sp.status = 'posted'
             GROUP BY sp.id, sp.payment_number, sp.supplier_id, sp.payment_date,
                      sp.amount, sp.payment_method, sp.reference_number
             HAVING remaining_amount > 0
             ORDER BY sp.payment_date DESC, sp.id DESC
             LIMIT 200",
            [
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $supplierId, $tenant['organization_id'], $tenant['organization_unit_id'],
            ]
        )->getResultArray();
    }

    public function supplierPayables(int $supplierId): array
    {
        $tenant = $this->currentTenant();
        $supplier = $this->db->table('suppliers')->where('id', $supplierId)
            ->where('organization_id', $tenant['organization_id'])->get()->getRowArray();
        if (!$supplier) {
            throw DomainException::notFound('Supplier tidak ditemukan.');
        }

        $invoice = $this->db->query(
            "SELECT COALESCE(SUM(total_amount),0) AS total
             FROM purchase_invoices
             WHERE supplier_id = ? AND organization_id = ? AND organization_unit_id = ?
               AND status = 'posted' AND deleted_at IS NULL",
            [$supplierId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        // Only active allocations from posted payments reduce supplier AP.
        $paid = $this->db->query(
            "SELECT COALESCE(SUM(spa.allocated_amount),0) AS total
             FROM supplier_payment_allocations spa
             INNER JOIN supplier_payments sp
                ON sp.id = spa.supplier_payment_id
               AND sp.organization_id = spa.organization_id
               AND sp.organization_unit_id = spa.organization_unit_id
             INNER JOIN purchase_invoices pi
                ON pi.id = spa.purchase_invoice_id
               AND pi.organization_id = spa.organization_id
               AND pi.organization_unit_id = spa.organization_unit_id
             WHERE pi.supplier_id = ?
               AND spa.organization_id = ? AND spa.organization_unit_id = ?
               AND spa.voided_at IS NULL
               AND sp.status = 'posted'
               AND pi.status = 'posted' AND pi.deleted_at IS NULL",
            [$supplierId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        // Return credits reduce AP only after the credit is posted and linked
        // to a posted supplier invoice; unallocated/approved returns do not.
        $returns = $this->db->query(
            "SELECT COALESCE(SUM(pra.credit_amount),0) AS total
             FROM purchase_return_invoice_allocations pra
             INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
             INNER JOIN purchase_returns pr
                ON pr.id = pri.purchase_return_id
               AND pr.organization_id = pra.organization_id
               AND pr.organization_unit_id = pra.organization_unit_id
             INNER JOIN purchase_invoices pi
                ON pi.id = pra.purchase_invoice_id
               AND pi.organization_id = pra.organization_id
               AND pi.organization_unit_id = pra.organization_unit_id
             WHERE pr.supplier_id = ?
               AND pra.organization_id = ? AND pra.organization_unit_id = ?
               AND pr.status = 'posted'
               AND pi.status = 'posted' AND pi.deleted_at IS NULL",
            [$supplierId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        $total = (string) ($invoice['total'] ?? '0.00');
        $allocated = (string) ($paid['total'] ?? '0.00');
        $credit = (string) ($returns['total'] ?? '0.00');

        // Calculate outstanding per invoice so an over-credit or overpayment
        // on one invoice cannot silently offset another invoice's debt.
        $outstandingRow = $this->db->query(
            "SELECT COALESCE(SUM(GREATEST(
                pi.total_amount - COALESCE(payment_totals.paid_amount, 0)
                    - COALESCE(return_totals.credit_amount, 0),
                0
             )), 0) AS outstanding
             FROM purchase_invoices pi
             LEFT JOIN (
                SELECT spa.purchase_invoice_id, SUM(spa.allocated_amount) AS paid_amount
                FROM supplier_payment_allocations spa
                INNER JOIN supplier_payments sp
                    ON sp.id = spa.supplier_payment_id
                   AND sp.organization_id = spa.organization_id
                   AND sp.organization_unit_id = spa.organization_unit_id
                WHERE spa.organization_id = ? AND spa.organization_unit_id = ?
                  AND spa.voided_at IS NULL AND sp.status = 'posted'
                GROUP BY spa.purchase_invoice_id
             ) payment_totals ON payment_totals.purchase_invoice_id = pi.id
             LEFT JOIN (
                SELECT pra.purchase_invoice_id, SUM(pra.credit_amount) AS credit_amount
                FROM purchase_return_invoice_allocations pra
                INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
                INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                   AND pr.organization_id = pra.organization_id
                   AND pr.organization_unit_id = pra.organization_unit_id
                WHERE pra.organization_id = ? AND pra.organization_unit_id = ?
                  AND pr.status = 'posted'
                GROUP BY pra.purchase_invoice_id
             ) return_totals ON return_totals.purchase_invoice_id = pi.id
             WHERE pi.supplier_id = ? AND pi.organization_id = ? AND pi.organization_unit_id = ?
               AND pi.status = 'posted' AND pi.deleted_at IS NULL",
            [
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $supplierId, $tenant['organization_id'], $tenant['organization_unit_id'],
            ]
        )->getRowArray();
        $outstanding = (string) ($outstandingRow['outstanding'] ?? '0.00');
        return [
            'supplier_id' => $supplierId,
            'supplier_name' => $supplier['name'],
            'posted_invoice_total' => $total,
            'allocated_payment_total' => $allocated,
            'approved_return_credit_total' => $credit,
            'outstanding_amount' => $outstanding,
        ];
    }

    private function lockInvoiceDependencies(array $invoice, array $tenant): void
    {
        if (!empty($invoice['purchase_order_id'])) {
            $po = $this->db->query(
                'SELECT id FROM purchase_orders WHERE id = ? AND organization_id = ? AND organization_unit_id = ? FOR UPDATE',
                [(int) $invoice['purchase_order_id'], $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if (!$po) {
                throw DomainException::conflict('Purchase Order sumber invoice tidak lagi tersedia.');
            }
            $this->db->query('SELECT id FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id FOR UPDATE', [(int) $invoice['purchase_order_id']])->getResultArray();
        }
        $rows = $this->db->query(
            'SELECT DISTINCT gri.goods_receipt_id FROM purchase_invoice_receipt_allocations pira
             INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
             INNER JOIN goods_receipt_items gri ON gri.id = pira.goods_receipt_item_id
             WHERE pii.purchase_invoice_id = ? ORDER BY gri.goods_receipt_id',
            [$invoice['id']]
        )->getResultArray();
        $grIds = array_map(static fn ($r) => (int) $r['goods_receipt_id'], $rows);
        if ($grIds !== []) {
            $this->lockReceiptHeaders($grIds, $tenant);
            $ids = $this->db->query(
                'SELECT pira.goods_receipt_item_id FROM purchase_invoice_receipt_allocations pira
                 INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                 WHERE pii.purchase_invoice_id = ? ORDER BY pira.goods_receipt_item_id',
                [$invoice['id']]
            )->getResultArray();
            $this->lockReceiptItems(array_map(static fn ($r) => (int) $r['goods_receipt_item_id'], $ids), $tenant);
        }
    }

    private function assertInvoiceAllocationsComplete(int $invoiceId, array $tenant): void
    {
        $lines = $this->db->query(
            'SELECT pii.id, pii.quantity_base, COALESCE(SUM(pira.quantity_base_allocated),0) AS allocated
             FROM purchase_invoice_items pii
             LEFT JOIN purchase_invoice_receipt_allocations pira
               ON pira.purchase_invoice_item_id = pii.id
              AND pira.organization_id = ?
              AND pira.organization_unit_id = ?
             WHERE pii.purchase_invoice_id = ? GROUP BY pii.id, pii.quantity_base',
            [$tenant['organization_id'], $tenant['organization_unit_id'], $invoiceId]
        )->getResultArray();
        if ($lines === []) {
            throw DomainException::conflict('Invoice tidak memiliki detail.');
        }
        foreach ($lines as $line) {
            if (bccomp((string) $line['quantity_base'], (string) $line['allocated'], 3) !== 0) {
                throw DomainException::conflict('Alokasi Goods Receipt belum sama dengan kuantitas item invoice.');
            }
        }
        $invalid = $this->db->query(
            "SELECT COUNT(*) AS total FROM purchase_invoice_receipt_allocations pira
             INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
             INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
             INNER JOIN goods_receipt_items gri ON gri.id = pira.goods_receipt_item_id
             INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
             WHERE pii.purchase_invoice_id = ?
               AND pira.organization_id = ?
               AND pira.organization_unit_id = ?
               AND (gr.status <> 'posted'
                 OR gr.organization_id <> ?
                 OR gr.organization_unit_id <> ?
                 OR gr.supplier_id <> pi.supplier_id
                 OR NOT (gr.purchase_order_id <=> pi.purchase_order_id))",
            [
                $invoiceId,
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
            ]
        )->getRowArray();
        if ((int) ($invalid['total'] ?? 0) > 0) {
            throw DomainException::conflict('Semua Goods Receipt invoice harus posted dan berada pada tenant aktif.');
        }
    }

    private function assertReceiptQuantityAvailable(int $grItemId, string $requested, string $receiptQty): void
    {
        $tenant = $this->currentTenant();
        $used = $this->db->query(
            "SELECT
                (SELECT COALESCE(SUM(pira.quantity_base_allocated),0)
                 FROM purchase_invoice_receipt_allocations pira
                 INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                 INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                 WHERE pira.goods_receipt_item_id = ?
                   AND pira.organization_id = ?
                   AND pira.organization_unit_id = ?
                   AND pi.organization_id = ?
                   AND pi.organization_unit_id = ?
                   AND pi.status <> 'void'
                   AND pi.deleted_at IS NULL)
                + COALESCE((
                    SELECT SUM(COALESCE(pri.uninvoiced_quantity_base, 0))
                    FROM purchase_return_items pri
                    INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                    WHERE pri.goods_receipt_item_id = ?
                      AND pr.status = 'posted'
                      AND pr.organization_id = ?
                      AND pr.organization_unit_id = ?
                ),0) AS total",
            [
                $grItemId,
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $grItemId,
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
            ]
        )->getRowArray();
        $remaining = bcsub($receiptQty, (string) ($used['total'] ?? '0'), 3);
        if (bccomp($requested, $remaining, 3) > 0) {
            throw DomainException::conflict('Kuantitas alokasi melebihi sisa Goods Receipt setelah memperhitungkan invoice dan retur supplier.');
        }
    }

    private function findInvoice(int $id, array $tenant, bool $forUpdate = false): array
    {
        $sql = 'SELECT * FROM purchase_invoices WHERE id = ? AND organization_id = ? AND organization_unit_id = ? AND deleted_at IS NULL';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->query($sql, [$id, $tenant['organization_id'], $tenant['organization_unit_id']])->getRowArray();
        if (!$row) {
            throw DomainException::notFound('Invoice pembelian tidak ditemukan.');
        }
        return $row;
    }

    private function lockReceiptHeaders(array $ids, array $tenant): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        sort($ids);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return $this->db->query(
            "SELECT * FROM goods_receipts WHERE id IN ({$marks}) AND organization_id = ? AND organization_unit_id = ? ORDER BY id FOR UPDATE",
            array_merge($ids, [$tenant['organization_id'], $tenant['organization_unit_id']])
        )->getResultArray();
    }

    private function lockReceiptItems(array $ids, array $tenant): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        sort($ids);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        return $this->db->query(
            "SELECT gri.* FROM goods_receipt_items gri INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
             WHERE gri.id IN ({$marks}) AND gr.organization_id = ? AND gr.organization_unit_id = ?
             ORDER BY gri.id FOR UPDATE",
            array_merge($ids, [$tenant['organization_id'], $tenant['organization_unit_id']])
        )->getResultArray();
    }

    private function transaction(callable $callback): mixed
    {
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi purchase invoice.');
        }
        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi database gagal.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal melakukan commit transaksi purchase invoice.');
            }
            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function positiveDecimal(mixed $value, string $label, int $scale): string
    {
        if (!is_numeric($value) || !is_finite((float) $value)) {
            throw DomainException::validation("{$label} tidak valid.");
        }
        $number = bcadd((string) $value, '0', $scale);
        if (bccomp($number, '0', $scale) <= 0) {
            throw DomainException::validation("{$label} harus lebih besar dari nol.");
        }
        return $number;
    }

    private function nonNegativeMoney(mixed $value, string $label): string
    {
        if ($value === null || !is_numeric($value) || !is_finite((float) $value)) {
            throw DomainException::validation("{$label} tidak valid.");
        }
        $number = bcadd((string) $value, '0', self::MONEY_SCALE);
        if (bccomp($number, '0', self::MONEY_SCALE) < 0) {
            throw DomainException::validation("{$label} tidak boleh negatif.");
        }
        return $number;
    }

    private function date(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw DomainException::validation('Format tanggal harus YYYY-MM-DD.');
        }
        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
