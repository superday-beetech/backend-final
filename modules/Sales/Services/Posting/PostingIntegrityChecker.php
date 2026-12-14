<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Posting;

use CodeIgniter\Database\BaseConnection;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Sales\Services\Support\SaleLogger;
use RuntimeException;

/**
 * Jaring pengaman sebelum commit: item teralokasi penuh, subtotal item
 * sama dengan header, dan kuantitas item sama dengan pergerakan stok.
 *
 * Body identik dengan SalesService::assertPostingIntegrity().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (via SalePoster) SEBELUM update status & payment.
 */
final class PostingIntegrityChecker
{
    private BaseConnection $db;
    private InventoryPolicyService $inventoryPolicies;
    private SaleLogger $logger;

    public function __construct(
        BaseConnection $db,
        InventoryPolicyService $inventoryPolicies,
        SaleLogger $logger
    ) {
        $this->db = $db;
        $this->inventoryPolicies = $inventoryPolicies;
        $this->logger = $logger;
    }

    public function check(int $saleId, array $sale): void
    {
        $items = $this->db->query(
            'SELECT COALESCE(SUM(subtotal), 0) AS subtotal_sum
             FROM sale_items
             WHERE sale_id = ?',
            [$saleId]
        )->getRowArray();

        $allocationItems = $this->db->query(
            'SELECT product_id, batch_id, quantity_base
             FROM sale_items
             WHERE sale_id = ?
             ORDER BY product_id ASC, id ASC',
            [$saleId]
        )->getResultArray();

        $expectedStockQuantity = 0.0;
        $invalidTrackingReferences = 0;

        foreach ($allocationItems as $allocationItem) {
            $policy = $this->inventoryPolicies->resolve(
                (int) $sale['organization_id'],
                (int) $sale['organization_unit_id'],
                (int) $allocationItem['product_id']
            );

            $hasBatch = $allocationItem['batch_id'] !== null
                && (int) $allocationItem['batch_id'] > 0;

            if (!$policy['stock_managed']) {
                if ($hasBatch) {
                    $invalidTrackingReferences++;
                }
                continue;
            }

            $expectedStockQuantity += (float) $allocationItem['quantity_base'];

            if (
                ($policy['tracking_method'] === 'none' && $hasBatch)
                || ($policy['tracking_method'] !== 'none' && !$hasBatch)
            ) {
                $invalidTrackingReferences++;
            }
        }

        $moved = $this->db->query(
            "SELECT COALESCE(SUM(quantity_out), 0) AS out_sum
             FROM stock_movements
             WHERE reference_type = 'sale'
               AND reference_id = ?
               AND organization_id = ?
               AND organization_unit_id = ?
               AND movement_type = 'out'",
            [
                $saleId,
                (int) $sale['organization_id'],
                (int) $sale['organization_unit_id'],
            ]
        )->getRowArray();

        $problems = [];

        if ($invalidTrackingReferences > 0) {
            $problems[] = 'referensi lot/serial tidak sesuai kebijakan tracking produk';
        }

        if (
            abs((float) $items['subtotal_sum'] - (float) $sale['subtotal']) > 0.01
        ) {
            $problems[] = 'subtotal item tidak sama dengan subtotal transaksi';
        }

        if (
            abs($expectedStockQuantity - (float) $moved['out_sum']) > 0.001
        ) {
            $problems[] = 'kuantitas item persediaan tidak sama dengan pergerakan stok';
        }

        if ($problems !== []) {
            $this->logger->event('posting.integrity_failed', [
                'sale_id'  => $saleId,
                'problems' => $problems,
            ], 'error');

            throw new RuntimeException(
                'Verifikasi integritas transaksi gagal. Transaksi dibatalkan.'
            );
        }
    }
}
