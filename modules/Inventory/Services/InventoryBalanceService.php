<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Location-level inventory balance operations.
 *
 * inventory_balances is authoritative per location and batch.
 * product_batches.quantity_remaining is the aggregate across all locations.
 */
final class InventoryBalanceService
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function resolveDefaultLocationId(int $organizationId, int $unitId): int
    {
        return $this->resolveLocationId($organizationId, $unitId, null);
    }

    public function resolveLocationId(
        int $organizationId,
        int $unitId,
        ?int $locationId
    ): int {
        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Konteks organisasi/unit inventory tidak valid.');
        }

        $builder = $this->db->table('inventory_locations')
            ->select('id')
            ->where('organization_id', $organizationId)
            ->where('organization_unit_id', $unitId)
            ->where('is_active', 1);

        if ($locationId !== null) {
            if ($locationId < 1) {
                throw new InvalidArgumentException('ID lokasi inventory tidak valid.');
            }
            $builder->where('id', $locationId);
        } else {
            $builder->where('is_default', 1);
        }

        $locations = $builder->orderBy('id', 'ASC')->get()->getResultArray();

        if (count($locations) !== 1) {
            throw new RuntimeException(
                $locationId !== null && $locationId > 0
                    ? 'Lokasi inventory tidak aktif atau bukan milik unit aktif.'
                    : 'Unit aktif harus memiliki tepat satu lokasi inventory default yang aktif.'
            );
        }

        return (int) $locations[0]['id'];
    }

    /**
     * Set a location balance to an authoritative counted/received quantity.
     * Callers must hold the corresponding batch/location locks.
     */
    public function syncBatchBalance(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId,
        float $quantityOnHand,
        float $unitCost
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantityOnHand, $unitCost);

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

    /**
     * Atomically decreases one location's available quantity.
     * The caller also decreases product_batches.quantity_remaining by the same
     * amount in the same DB transaction to maintain the aggregate invariant.
     */
    public function decreaseBatchBalance(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId,
        float $quantity
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);

        if (!is_finite($quantity) || $quantity <= 0) {
            throw new InvalidArgumentException('Kuantitas pengurangan saldo tidak valid.');
        }

        $quantity = round($quantity, 3);
        $result = $this->db->query(
            'UPDATE inventory_balances
             SET quantity_on_hand = quantity_on_hand - ?,
                 quantity_available = quantity_available - ?,
                 updated_at = ?
             WHERE organization_id = ?
               AND organization_unit_id = ?
               AND location_id = ?
               AND product_id = ?
               AND batch_id = ?
               AND quantity_available >= ?
               AND quantity_on_hand >= ?',
            [
                $quantity, $quantity, date('Y-m-d H:i:s'),
                $organizationId, $unitId, $locationId, $productId, $batchId,
                $quantity, $quantity,
            ]
        );

        if ($result === false || $this->db->affectedRows() !== 1) {
            throw new RuntimeException(
                'Saldo batch pada lokasi yang dipilih tidak mencukupi atau telah berubah.'
            );
        }
    }

    /**
     * Atomically increases one location's quantity for a known batch.
     */
    public function increaseBatchBalance(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId,
        float $quantity,
        float $unitCost
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantity, $unitCost);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Kuantitas penambahan saldo harus lebih besar dari nol.');
        }

        $quantity = round($quantity, 3);
        $now = date('Y-m-d H:i:s');
        $result = $this->db->query(
            'INSERT INTO inventory_balances
                (organization_id, organization_unit_id, location_id, product_id,
                 batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                 unit_cost, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 quantity_on_hand = quantity_on_hand + VALUES(quantity_on_hand),
                 quantity_available = quantity_available + VALUES(quantity_available),
                 unit_cost = VALUES(unit_cost),
                 updated_at = VALUES(updated_at)',
            [
                $organizationId, $unitId, $locationId, $productId, $batchId,
                $quantity, $quantity, round($unitCost, 6), $now, $now,
            ]
        );

        if ($result === false) {
            throw new RuntimeException('Gagal menambah saldo inventory pada lokasi tujuan.');
        }
    }

    private function assertIdentity(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId
    ): void {
        if (
            $organizationId < 1 || $unitId < 1 || $locationId < 1
            || $productId < 1 || $batchId < 1
        ) {
            throw new InvalidArgumentException('Identitas saldo inventory tidak valid.');
        }
    }

    private function assertNonNegative(float $quantity, float $unitCost): void
    {
        if (
            !is_finite($quantity) || $quantity < 0
            || !is_finite($unitCost) || $unitCost < 0
        ) {
            throw new InvalidArgumentException('Kuantitas atau biaya saldo inventory tidak valid.');
        }
    }
}
