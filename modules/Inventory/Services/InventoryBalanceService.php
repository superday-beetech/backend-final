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
 * - batch_id = NULL: Represents a product configured without lot/batch tracking.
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
        ?int $batchId, // NULL jika tanpa batch
        float $quantity,
        float $unitCost,
        string $receivedAt,
        ?string $expiredAt = null
    ): void {
        $batchId = $this->normalizeBatchId($batchId);
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantity, $unitCost);

        $quantity = round($quantity, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();

        // A. Insert ke inventory_layers (Sumber kebenaran untuk FIFO/FEFO/LIFO)
        $layerSql = 'INSERT INTO inventory_layers
                     (organization_id, organization_unit_id, location_id, product_id,
                      batch_id, quantity_on_hand, unit_cost, received_at, expired_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        $this->db->query($layerSql, [
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantity, $cost, $receivedAt, $expiredAt, $now, $now
        ]);

        // B. Upsert ke inventory_balances (Sumber kebenaran untuk ketersediaan & reservasi cepat)
        $balanceSql = 'INSERT INTO inventory_balances
                          (organization_id, organization_unit_id, location_id, product_id,
                           batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                           unit_cost, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?) AS new_data
                       ON DUPLICATE KEY UPDATE
                           quantity_on_hand = quantity_on_hand + new_data.quantity_on_hand,
                           quantity_available = quantity_available + new_data.quantity_available,
                           updated_at = new_data.updated_at';

        // Catatan: unit_cost di balance TIDAK di-update saat receive untuk menjaga integritas
        // jika Anda menggunakan Average Cost di level summary, atau biarkan saja sebagai referensi terakhir.

        $this->db->query($balanceSql, [
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantity, $quantity, $cost, $now, $now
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
        ?int $batchId,
        float $quantityToConsume,
        string $valuationMethod = self::METHOD_FIFO,
        ?string $asOfDate = null,
        bool $requireExpiry = false
    ): array {
        $batchId = $this->normalizeBatchId($batchId);

        if (!in_array($valuationMethod, [self::METHOD_FIFO, self::METHOD_FEFO, self::METHOD_LIFO])) {
            throw new InvalidArgumentException('Metode valuasi tidak didukung.');
        }
        if ($quantityToConsume <= 0) {
            throw new InvalidArgumentException('Kuantitas pengeluaran harus lebih dari nol.');
        }

        $quantityToConsume = round($quantityToConsume, 3);
        $now = date('Y-m-d H:i:s');

        // 1. Tentukan urutan pengambilan berdasarkan metode
        $orderBy = match ($valuationMethod) {
            self::METHOD_FIFO => 'received_at ASC, id ASC',
            self::METHOD_FEFO => "COALESCE(expired_at, '9999-12-31') ASC, received_at ASC, id ASC", // Expired terdekat dulu
            self::METHOD_LIFO => 'received_at DESC, id DESC',
        };

        // Lock layer rows before calculating consumption to avoid concurrent double issue.
        $this->db->transStart();

        // 2. Ambil layer yang tersedia
        $layers = $this->db->query(
            "SELECT id, quantity_on_hand, unit_cost, received_at, expired_at
             FROM inventory_layers
             WHERE organization_id = ?
               AND organization_unit_id = ?
               AND location_id = ?
               AND product_id = ?
               AND batch_id <=> ?
               AND quantity_on_hand > 0
               AND (? = 0 OR expired_at IS NOT NULL)
               AND (? IS NULL OR expired_at IS NULL OR expired_at >= ?)
             ORDER BY {$orderBy}
             FOR UPDATE",
            [$organizationId, $unitId, $locationId, $productId, $batchId, (int) $requireExpiry, $asOfDate, $asOfDate]
        )->getResultArray();

        if (empty($layers)) {
            $this->db->transRollback();
            throw new RuntimeException('Tidak ada lapisan inventory yang tersedia.');
        }

        $remainingToConsume = $quantityToConsume;
        $consumedLayers = [];

        foreach ($layers as $layer) {
            if ($remainingToConsume <= 0.0001) {
                break;
            }

            $layerId = (int) $layer['id'];
            $layerQty = (float) $layer['quantity_on_hand'];
            $layerCost = (float) $layer['unit_cost'];

            $takeQty = min($remainingToConsume, $layerQty);
            $newLayerQty = $layerQty - $takeQty;

            // 3. Update atau Hapus layer
            if ($newLayerQty <= 0.0001) {
                $this->db->query('DELETE FROM inventory_layers WHERE id = ?', [$layerId]);
            } else {
                $this->db->query(
                    'UPDATE inventory_layers SET quantity_on_hand = ?, updated_at = ? WHERE id = ?',
                    [round($newLayerQty, 3), $now, $layerId]
                );
            }

            $consumedLayers[] = [
                'layer_id' => $layerId,
                'quantity' => $takeQty,
                'unit_cost' => $layerCost,
                'total_cost' => $takeQty * $layerCost,
                'received_at' => $layer['received_at'],
                'expired_at' => $layer['expired_at'],
            ];

            $remainingToConsume -= $takeQty;
        }

        // 4. Kurangi saldo ringkasan (inventory_balances)
        if ($remainingToConsume > 0.0001) {
            $this->db->transRollback();
            throw new RuntimeException("Stok tidak mencukupi. Kekurangan: {$remainingToConsume}");
        }

        $balanceUpdateSql = 'UPDATE inventory_balances
                             SET quantity_on_hand = quantity_on_hand - ?,
                                 quantity_available = quantity_available - ?,
                                 updated_at = ?
                             WHERE organization_id = ?
                               AND organization_unit_id = ?
                               AND location_id = ?
                               AND product_id = ?
                               AND batch_id <=> ?
                               AND quantity_available >= ?'; // Mencegah race condition

        $result = $this->db->query($balanceUpdateSql, [
            $quantityToConsume, $quantityToConsume, $now,
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantityToConsume
        ]);

        if ($result === false || $this->db->affectedRows() !== 1) {
            $this->db->transRollback();
            throw new RuntimeException('Gagal memperbarui saldo ringkasan. Kemungkinan terjadi race condition.');
        }

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Transaksi inventory gagal.');
        }

        // Kembalikan detail layer agar Controller/Service lain bisa mencatat Jurnal HPP yang 100% akurat
        return $consumedLayers;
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
        ?int $batchId,
        float $quantityOnHand,
        float $unitCost
    ): void {
        $batchId = $this->normalizeBatchId($batchId);
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantityOnHand, $unitCost);

        $targetQuantity = round($quantityOnHand, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

        $balance = $this->db->query(
            'SELECT quantity_reserved FROM inventory_balances
             WHERE organization_id = ? AND organization_unit_id = ?
               AND location_id = ? AND product_id = ? AND batch_id <=> ?
             FOR UPDATE',
            [$organizationId, $unitId, $locationId, $productId, $batchId]
        )->getRowArray();

        $reserved = (float) ($balance['quantity_reserved'] ?? 0);
        if ($reserved - $targetQuantity > 0.0005) {
            throw new RuntimeException('Jumlah hasil opname lebih kecil daripada stok yang sedang direservasi.');
        }

        // Reconcile valuation layers to the counted quantity. Updating only
        // inventory_balances would leave FIFO/FEFO valuation out of sync.
        $layers = $this->db->query(
            'SELECT id, quantity_on_hand
             FROM inventory_layers
             WHERE organization_id = ? AND organization_unit_id = ?
               AND location_id = ? AND product_id = ? AND batch_id <=> ?
               AND quantity_on_hand > 0
             ORDER BY received_at ASC, id ASC
             FOR UPDATE',
            [$organizationId, $unitId, $locationId, $productId, $batchId]
        )->getResultArray();

        $layerQuantity = 0.0;
        foreach ($layers as $layer) {
            $layerQuantity += (float) $layer['quantity_on_hand'];
        }

        $difference = round($targetQuantity - $layerQuantity, 3);
        if ($difference > 0.0005) {
            $expiredAt = null;
            if ($batchId !== null) {
                $batch = $this->db->query(
                    'SELECT expired_at FROM product_batches
                     WHERE id = ? AND product_id = ?
                       AND organization_id = ? AND organization_unit_id = ?',
                    [$batchId, $productId, $organizationId, $unitId]
                )->getRowArray();
                if ($batch === null) {
                    throw new RuntimeException('Lot tidak ditemukan saat merekonsiliasi layer opname.');
                }
                $expiredAt = $batch['expired_at'];
            }

            $this->db->table('inventory_layers')->insert([
                'organization_id' => $organizationId,
                'organization_unit_id' => $unitId,
                'location_id' => $locationId,
                'product_id' => $productId,
                'batch_id' => $batchId,
                'quantity_on_hand' => $difference,
                'unit_cost' => $cost,
                'received_at' => $now,
                'expired_at' => $expiredAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } elseif ($difference < -0.0005) {
            $remaining = abs($difference);
            foreach ($layers as $layer) {
                if ($remaining <= 0.0005) {
                    break;
                }

                $layerId = (int) $layer['id'];
                $available = (float) $layer['quantity_on_hand'];
                $take = min($available, $remaining);
                $left = round($available - $take, 3);

                if ($left <= 0.0005) {
                    $this->db->table('inventory_layers')->where('id', $layerId)->delete();
                } else {
                    $this->db->table('inventory_layers')->where('id', $layerId)->update([
                        'quantity_on_hand' => $left,
                        'updated_at' => $now,
                    ]);
                }

                $remaining = round($remaining - $take, 3);
            }

            if ($remaining > 0.0005) {
                throw new RuntimeException('Layer valuasi tidak cukup untuk menyelaraskan hasil opname.');
            }
        }

        $sql = 'INSERT INTO inventory_balances
                    (organization_id, organization_unit_id, location_id, product_id,
                     batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                     unit_cost, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?) AS new_data
                 ON DUPLICATE KEY UPDATE
                     quantity_on_hand = new_data.quantity_on_hand,
                     quantity_available = new_data.quantity_on_hand - quantity_reserved,
                     unit_cost = new_data.unit_cost,
                     updated_at = new_data.updated_at';

        $result = $this->db->query($sql, [
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $targetQuantity, $targetQuantity - $reserved, $cost, $now, $now,
        ]);

        if ($result === false) {
            throw new RuntimeException('Gagal menyelaraskan saldo inventory per lokasi.');
        }
    }

    private function normalizeBatchId(?int $batchId): ?int
    {
        // Legacy callers may still pass 0. Persist NULL as the canonical
        // no-lot identity; inventory_balances.batch_key handles uniqueness.
        return $batchId !== null && $batchId > 0 ? $batchId : null;
    }

    private function assertIdentity(int $orgId, int $unitId, int $locId, int $prodId, ?int $batchId): void
    {
        if ($orgId < 1 || $unitId < 1 || $locId < 1 || $prodId < 1 || ($batchId !== null && $batchId < 1)) {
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
