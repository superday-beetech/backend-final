<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Location-level inventory operations supporting FIFO, FEFO, and LIFO.
 *
 * - inventory_balances: Authoritative for total quantity & reservation per location/batch.
 * - inventory_layers: Authoritative for cost valuation (FIFO/FEFO/LIFO).
 * - batch_id = 0: Represents a product configured without lot/batch tracking.
 */
final class InventoryBalanceService
{
    public const METHOD_FIFO = 'FIFO';
    public const METHOD_FEFO = 'FEFO';
    public const METHOD_LIFO = 'LIFO';

    public function __construct(private BaseConnection $db)
    {
    }

    public function resolveDefaultLocationId(int $organizationId, int $unitId): int
    {
        return $this->resolveLocationId($organizationId, $unitId, 0);
    }

    public function resolveLocationId(int $organizationId, int $unitId, int $locationId): int
    {
        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Konteks organisasi/unit inventory tidak valid.');
        }

        $builder = $this->db->table('inventory_locations')
            ->select('id')
            ->where('organization_id', $organizationId)
            ->where('organization_unit_id', $unitId)
            ->where('is_active', 1);

        if ($locationId > 0) {
            $builder->where('id', $locationId);
        } else {
            $builder->where('is_default', 1);
        }

        $locations = $builder->orderBy('id', 'ASC')->limit(2)->get()->getResultArray();

        if (count($locations) !== 1) {
            throw new RuntimeException(
                $locationId > 0
                    ? 'Lokasi inventory tidak aktif atau bukan milik unit aktif.'
                    : 'Unit aktif harus memiliki tepat satu lokasi inventory default yang aktif.'
            );
        }

        return (int) $locations[0]['id'];
    }

    /**
     * 1. PENERIMAAN BARANG (RECEIVE)
     * Membuat layer baru (untuk costing) DAN mengupdate saldo ringkasan.
     */
    public function receiveInventory(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId, // 0 jika tanpa batch
        float $quantity,
        float $unitCost,
        string $receivedAt,
        ?string $expiredAt = null
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantity, $unitCost);

        $quantity = round($quantity, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');
        $dbBatchId = $batchId > 0 ? $batchId : null;

        $this->db->transStart();

        // B. Upsert ke inventory_balances (Sumber kebenaran untuk ketersediaan & reservasi cepat)
        $balanceSql = 'INSERT INTO inventory_balances
                          (organization_id, organization_unit_id, location_id, product_id,
                           batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                           unit_cost, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?) AS new_data
                       ON DUPLICATE KEY UPDATE
                           unit_cost = CASE
                               WHEN inventory_balances.quantity_on_hand + new_data.quantity_on_hand > 0
                               THEN (
                                   (inventory_balances.quantity_on_hand * inventory_balances.unit_cost)
                                   + (new_data.quantity_on_hand * new_data.unit_cost)
                               ) / (inventory_balances.quantity_on_hand + new_data.quantity_on_hand)
                               ELSE new_data.unit_cost
                           END,
                           quantity_on_hand = inventory_balances.quantity_on_hand + new_data.quantity_on_hand,
                           quantity_available = inventory_balances.quantity_available + new_data.quantity_available,
                           updated_at = new_data.updated_at';

        // Catatan: unit_cost di balance TIDAK di-update saat receive untuk menjaga integritas
        // jika Anda menggunakan Average Cost di level summary, atau biarkan saja sebagai referensi terakhir.

        $this->db->query($balanceSql, [
            $organizationId, $unitId, $locationId, $productId, $dbBatchId,
            $quantity, $quantity, $cost, $now, $now
        ]);

        // Maintain the same lock order as issue and stock opname: balance first, then layer.
        $layerSql = 'INSERT INTO inventory_layers
                     (organization_id, organization_unit_id, location_id, product_id,
                      batch_id, quantity_on_hand, unit_cost, received_at, expired_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        $this->db->query($layerSql, [
            $organizationId, $unitId, $locationId, $productId, $dbBatchId,
            $quantity, $cost, $receivedAt, $expiredAt, $now, $now
        ]);

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Gagal memproses penerimaan inventory.');
        }
    }

    /**
     * 2. PENGELUARAN BARANG (CONSUME) - Mendukung FIFO, FEFO, LIFO
     *
     * @return array Detail layer yang terpakai untuk pencatatan HPP/COGS yang akurat.
     *               Contoh: [['layer_id' => 1, 'qty' => 5, 'cost' => 10000], ...]
     */
    public function consumeInventory(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        int $batchId,
        float $quantityToConsume,
        string $valuationMethod = self::METHOD_FIFO
    ): array {
        if (!in_array($valuationMethod, [self::METHOD_FIFO, self::METHOD_FEFO, self::METHOD_LIFO], true)) {
            throw new InvalidArgumentException('Metode valuasi tidak didukung.');
        }
        if (
            $organizationId < 1 || $unitId < 1 || $locationId < 1 ||
            $productId < 1 || $batchId < 0 ||
            !is_finite($quantityToConsume) || $quantityToConsume <= 0
        ) {
            throw new InvalidArgumentException('Identitas atau kuantitas pengeluaran inventory tidak valid.');
        }

        $quantityToConsume = round($quantityToConsume, 3);
        $dbBatchId = $batchId > 0 ? $batchId : null;
        $now = date('Y-m-d H:i:s');
        $orderBy = match ($valuationMethod) {
            self::METHOD_FIFO => 'received_at ASC, id ASC',
            self::METHOD_FEFO => 'expired_at IS NULL ASC, expired_at ASC, received_at ASC, id ASC',
            self::METHOD_LIFO => 'received_at DESC, id DESC',
        };

        $this->db->transBegin();

        try {
            // Lock the summary row first, then valuation layers.
            $balance = $this->db->query(
                'SELECT id, quantity_available
                 FROM inventory_balances
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND location_id = ? AND product_id = ? AND batch_id <=> ?
                 FOR UPDATE',
                [$organizationId, $unitId, $locationId, $productId, $dbBatchId]
            )->getRowArray();

            if ($balance === null || (float) $balance['quantity_available'] + 0.000001 < $quantityToConsume) {
                throw new RuntimeException('Stok tersedia tidak mencukupi untuk pengeluaran inventory.');
            }

            $layers = $this->db->query(
                "SELECT id, quantity_on_hand, unit_cost, received_at, expired_at
                 FROM inventory_layers
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND location_id = ? AND product_id = ? AND batch_id <=> ?
                   AND quantity_on_hand > 0
                 ORDER BY {$orderBy}
                 FOR UPDATE",
                [$organizationId, $unitId, $locationId, $productId, $dbBatchId]
            )->getResultArray();

            $remaining = $quantityToConsume;
            $consumedLayers = [];

            foreach ($layers as $layer) {
                if ($remaining <= 0.000001) {
                    break;
                }

                $layerId = (int) $layer['id'];
                $layerQuantity = (float) $layer['quantity_on_hand'];
                $take = min($remaining, $layerQuantity);
                $left = round($layerQuantity - $take, 3);

                // Keep exhausted layers as valuation history.
                $updated = $this->db->table('inventory_layers')
                    ->where('id', $layerId)
                    ->where('organization_id', $organizationId)
                    ->where('organization_unit_id', $unitId)
                    ->update([
                        'quantity_on_hand' => max(0, $left),
                        'updated_at' => $now,
                    ]);

                if (!$updated) {
                    throw new RuntimeException('Gagal memperbarui layer inventory.');
                }

                $unitCost = (float) $layer['unit_cost'];
                $consumedLayers[] = [
                    'layer_id' => $layerId,
                    'quantity' => $take,
                    'unit_cost' => $unitCost,
                    'total_cost' => round($take * $unitCost, 6),
                    'received_at' => $layer['received_at'],
                    'expired_at' => $layer['expired_at'],
                ];
                $remaining = round($remaining - $take, 3);
            }

            if ($remaining > 0.000001) {
                throw new RuntimeException('Layer biaya tidak mencukupi untuk saldo yang akan dikeluarkan.');
            }

            $updatedBalance = $this->db->query(
                'UPDATE inventory_balances
                 SET quantity_on_hand = quantity_on_hand - ?,
                     quantity_available = quantity_available - ?,
                     updated_at = ?
                 WHERE id = ? AND quantity_available >= ?',
                [$quantityToConsume, $quantityToConsume, $now, (int) $balance['id'], $quantityToConsume]
            );

            if ($updatedBalance === false || $this->db->affectedRows() !== 1) {
                throw new RuntimeException('Gagal memperbarui saldo inventory; stok mungkin berubah bersamaan.');
            }

            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Transaksi pengeluaran inventory gagal.');
            }

            return $consumedLayers;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * 3. OPNAME / PENYESUAIAN (SYNC)
     * Mengganti total saldo secara paksa (misal: setelah stock opname fisik).
     * PERINGATAN: Ini akan menggeser unit_cost di tabel balance, tapi TIDAK menghapus history layer.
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
        $dbBatchId = $batchId > 0 ? $batchId : null;
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $balance = $this->db->query(
                'SELECT id, quantity_reserved
                 FROM inventory_balances
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND location_id = ? AND product_id = ? AND batch_id <=> ?
                 FOR UPDATE',
                [$organizationId, $unitId, $locationId, $productId, $dbBatchId]
            )->getRowArray();

            if ($balance !== null && (float) $balance['quantity_reserved'] > $quantity + 0.000001) {
                throw new RuntimeException('Kuantitas hasil opname tidak boleh lebih kecil dari stok yang direservasi.');
            }

            $layers = $this->db->query(
                'SELECT id, quantity_on_hand
                 FROM inventory_layers
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND location_id = ? AND product_id = ? AND batch_id <=> ?
                   AND quantity_on_hand > 0
                 ORDER BY received_at DESC, id DESC
                 FOR UPDATE',
                [$organizationId, $unitId, $locationId, $productId, $dbBatchId]
            )->getResultArray();

            $layerQuantity = round(array_sum(array_map(
                static fn (array $layer): float => (float) $layer['quantity_on_hand'],
                $layers
            )), 3);
            $difference = round($quantity - $layerQuantity, 3);

            if ($difference > 0.000001) {
                $expiredAt = null;
                if ($batchId > 0) {
                    $batch = $this->db->table('product_batches')
                        ->select('expired_at')
                        ->where('id', $batchId)
                        ->where('product_id', $productId)
                        ->where('organization_id', $organizationId)
                        ->where('organization_unit_id', $unitId)
                        ->get()
                        ->getRowArray();

                    if ($batch === null) {
                        throw new RuntimeException('Batch opname tidak ditemukan saat membuat layer penyesuaian.');
                    }
                    $expiredAt = $batch['expired_at'] !== null ? (string) $batch['expired_at'] : null;
                }

                $inserted = $this->db->table('inventory_layers')->insert([
                    'organization_id' => $organizationId,
                    'organization_unit_id' => $unitId,
                    'location_id' => $locationId,
                    'product_id' => $productId,
                    'batch_id' => $dbBatchId,
                    'quantity_on_hand' => $difference,
                    'unit_cost' => $cost,
                    'received_at' => $now,
                    'expired_at' => $expiredAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if (!$inserted) {
                    throw new RuntimeException('Gagal membuat layer biaya penyesuaian stock opname.');
                }
            } elseif ($difference < -0.000001) {
                $toReduce = abs($difference);

                foreach ($layers as $layer) {
                    if ($toReduce <= 0.000001) {
                        break;
                    }

                    $available = (float) $layer['quantity_on_hand'];
                    $reduction = min($available, $toReduce);
                    $remaining = round($available - $reduction, 3);

                    $updated = $this->db->table('inventory_layers')
                        ->where('id', (int) $layer['id'])
                        ->where('organization_id', $organizationId)
                        ->where('organization_unit_id', $unitId)
                        ->update([
                            'quantity_on_hand' => max(0, $remaining),
                            'updated_at' => $now,
                        ]);

                    if (!$updated) {
                        throw new RuntimeException('Gagal mengurangi layer biaya saat stock opname.');
                    }

                    $toReduce = round($toReduce - $reduction, 3);
                }

                if ($toReduce > 0.000001) {
                    throw new RuntimeException('Layer biaya tidak mencukupi untuk penyesuaian stock opname.');
                }
            }

            $sql = 'INSERT INTO inventory_balances
                        (organization_id, organization_unit_id, location_id, product_id,
                         batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                         unit_cost, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?) AS new_data
                     ON DUPLICATE KEY UPDATE
                         quantity_on_hand = new_data.quantity_on_hand,
                         quantity_available = new_data.quantity_on_hand - inventory_balances.quantity_reserved,
                         unit_cost = new_data.unit_cost,
                         updated_at = new_data.updated_at';

            $result = $this->db->query($sql, [
                $organizationId, $unitId, $locationId, $productId, $dbBatchId,
                $quantity, $quantity, $cost, $now, $now,
            ]);

            if ($result === false || $this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyelaraskan saldo dan layer inventory setelah stock opname.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function assertIdentity(int $orgId, int $unitId, int $locId, int $prodId, int $batchId): void
    {
        if ($orgId < 1 || $unitId < 1 || $locId < 1 || $prodId < 1 || $batchId < 0) {
            throw new InvalidArgumentException('Identitas saldo inventory tidak valid.');
        }
    }

    private function assertNonNegative(float $quantity, float $unitCost): void
    {
        if (!is_finite($quantity) || $quantity < 0 || !is_finite($unitCost) || $unitCost < 0) {
            throw new InvalidArgumentException('Kuantitas atau biaya saldo inventory tidak valid.');
        }
    }
}
