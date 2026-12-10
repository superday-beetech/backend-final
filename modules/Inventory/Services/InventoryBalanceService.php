<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Mirrors the resulting batch quantity into the location balance projection.
 * product_batches remains the batch-level quantity authority.
 */
final class InventoryBalanceService
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function resolveDefaultLocationId(int $organizationId, int $unitId): int
    {
        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Konteks organisasi/unit inventory tidak valid.');
        }

        $locations = $this->db->table('inventory_locations')
            ->select('id')
            ->where('organization_id', $organizationId)
            ->where('organization_unit_id', $unitId)
            ->where('is_default', 1)
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        if (count($locations) !== 1) {
            throw new RuntimeException(
                'Unit aktif harus memiliki tepat satu lokasi inventory default yang aktif.'
            );
        }

        return (int) $locations[0]['id'];
    }

    public function syncBatchBalance(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId,
        float $quantityOnHand,
        float $unitCost
    ): void {
        if (
            $organizationId < 1 || $unitId < 1 || $locationId < 1
            || $productId < 1 || $batchId < 1
        ) {
            throw new InvalidArgumentException('Identitas saldo inventory tidak valid.');
        }

        if (
            !is_finite($quantityOnHand) || $quantityOnHand < 0
            || !is_finite($unitCost) || $unitCost < 0
        ) {
            throw new InvalidArgumentException('Kuantitas atau biaya saldo inventory tidak valid.');
        }

        $quantity = round($quantityOnHand, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

        $result = $this->db->query(
            'INSERT INTO inventory_balances
                (organization_id, organization_unit_id, location_id, product_id,
                 batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                 unit_cost, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 quantity_on_hand = VALUES(quantity_on_hand),
                 quantity_available = GREATEST(
                     VALUES(quantity_on_hand) - quantity_reserved, 0
                 ),
                 unit_cost = VALUES(unit_cost),
                 updated_at = VALUES(updated_at)',
            [
                $organizationId, $unitId, $locationId, $productId, $batchId,
                $quantity, $quantity, $cost, $now, $now,
            ]
        );

        if ($result === false) {
            throw new RuntimeException('Gagal menyelaraskan saldo inventory per lokasi.');
        }
    }
}
