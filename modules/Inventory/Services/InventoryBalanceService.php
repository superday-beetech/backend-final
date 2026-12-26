<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Location-level inventory operations with independent issue strategy (FIFO/FEFO/manual) and costing (FIFO/weighted average).
 *
 * - inventory_balances: Authoritative for total quantity & reservation per location/batch.
 * - inventory_layers: Authoritative for cost valuation (FIFO/FEFO/LIFO).
 * - batch_id = NULL: Represents a product configured without lot/batch tracking.
 */
final class InventoryBalanceService
{
    public const METHOD_FIFO = 'FIFO';
    public const METHOD_FEFO = 'FEFO';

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
        ?int $batchId, // NULL untuk produk tanpa lot/serial
        float $quantity,
        float $unitCost,
        string $receivedAt,
        ?string $expiredAt = null,
        ?string $sourceType = null,
        ?int $sourceId = null
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantity, $unitCost);
        if (round($quantity, 3) <= 0) {
            throw new InvalidArgumentException('Kuantitas penerimaan inventory minimal 0,001.');
        }

        $quantity = round($quantity, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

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

        $this->db->query($balanceSql, [
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantity, $quantity, $cost, $now, $now
        ]);

        // Keep the global lock order consistent: summary balance first, then valuation layers.
        $layerSql = 'INSERT INTO inventory_layers
                     (organization_id, organization_unit_id, location_id, product_id,
                      batch_id, quantity_on_hand, unit_cost, received_at, expired_at,
                      source_type, source_id, source_quantity, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        $this->db->query($layerSql, [
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantity, $cost, $receivedAt, $expiredAt,
            $sourceType, $sourceId, $sourceType !== null ? $quantity : null, $now, $now
        ]);

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Gagal memproses penerimaan inventory.');
        }
    }

    /**
     * 2. PENGELUARAN BARANG (CONSUME) - Strategi FIFO/FEFO + costing FIFO/weighted average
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
        string $issueStrategy = self::METHOD_FIFO,
        string $costingMethod = 'fifo'
    ): array {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);

        $issueStrategy = strtoupper(trim($issueStrategy));
        $costingMethod = strtolower(trim($costingMethod));

        if (!in_array($issueStrategy, [self::METHOD_FIFO, self::METHOD_FEFO, 'MANUAL'], true)) {
            throw new InvalidArgumentException('Strategi pengeluaran inventory harus FIFO, FEFO, atau MANUAL.');
        }
        if (!in_array($costingMethod, ['fifo', 'weighted_average'], true)) {
            throw new InvalidArgumentException('Metode costing inventory harus FIFO atau weighted_average.');
        }
        if ($issueStrategy === 'MANUAL' && $batchId === null) {
            throw new InvalidArgumentException('Strategi pengeluaran manual wajib memilih batch/lot.');
        }
        if (!is_finite($quantityToConsume) || $quantityToConsume <= 0) {
            throw new InvalidArgumentException('Kuantitas pengeluaran harus berupa angka valid dan lebih dari nol.');
        }

        $quantityToConsume = round($quantityToConsume, 3);
        $now = date('Y-m-d H:i:s');

        // 1. Tentukan urutan pengambilan berdasarkan metode
        $orderBy = match ($issueStrategy) {
            self::METHOD_FIFO => 'received_at ASC, id ASC',
            self::METHOD_FEFO => '(expired_at IS NULL) ASC, expired_at ASC, received_at ASC, id ASC',
            // Manual means the caller has selected a specific batch; consume
            // that batch deterministically without crossing into another batch.
            'MANUAL' => 'received_at ASC, id ASC',
        };

        // Lock the summary balance first, then valuation layers. This matches
        // receipt and stock-opname lock ordering and prevents stale concurrent issues.
        $this->db->transStart();

        $balance = $this->db->query(
            'SELECT id, quantity_available, unit_cost
             FROM inventory_balances
             WHERE organization_id = ?
               AND organization_unit_id = ?
               AND location_id = ?
               AND product_id = ?
               AND batch_id <=> ?
             FOR UPDATE',
            [$organizationId, $unitId, $locationId, $productId, $batchId]
        )->getRowArray();

        if (
            $balance === null
            || (float) $balance['quantity_available'] + 0.000001 < $quantityToConsume
        ) {
            $this->db->transRollback();
            throw new RuntimeException('Stok tersedia tidak mencukupi untuk pengeluaran inventory.');
        }

        $layers = $this->db->query(
            "SELECT id, quantity_on_hand, unit_cost, received_at, expired_at
             FROM inventory_layers
             WHERE organization_id = ?
               AND organization_unit_id = ?
               AND location_id = ?
               AND product_id = ?
               AND batch_id <=> ?
               AND quantity_on_hand > 0
               AND (expired_at IS NULL OR expired_at >= ?)
             ORDER BY {$orderBy}
             FOR UPDATE",
            [$organizationId, $unitId, $locationId, $productId, $batchId, date('Y-m-d')]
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
            // Perpetual weighted-average uses the locked balance's moving
            // average cost; FIFO uses the cost stored on each consumed layer.
            $issueUnitCost = $costingMethod === 'weighted_average'
                ? (float) $balance['unit_cost']
                : $layerCost;

            $takeQty = min($remainingToConsume, $layerQty);
            $newLayerQty = $layerQty - $takeQty;

            // Keep depleted layers as valuation history; zero-quantity layers are ignored by issue queries.
            $this->db->query(
                'UPDATE inventory_layers SET quantity_on_hand = ?, updated_at = ? WHERE id = ?',
                [max(0, round($newLayerQty, 3)), $now, $layerId]
            );

            $consumedLayers[] = [
                'layer_id' => $layerId,
                'quantity' => $takeQty,
                'unit_cost' => $issueUnitCost,
                'total_cost' => $takeQty * $issueUnitCost,
                'received_at' => (string) $layer['received_at'],
                'expired_at' => $layer['expired_at'] !== null ? (string) $layer['expired_at'] : null,
                'costing_method' => $costingMethod,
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
     * Reverse exactly one source-linked receipt valuation layer.
     * Reversal is refused if the original layer has been consumed or its
     * summary balance has reservations, preventing stock from going negative.
     *
     * @return array{quantity:float,unit_cost:float,location_id:int,batch_id:?int}
     */
    public function reverseReceiptLayer(
        int $organizationId,
        int $unitId,
        int $layerId,
        int $receiptId
    ): array {
        $this->db->transStart();
        $layer = $this->db->query(
            "SELECT id, location_id, product_id, batch_id, quantity_on_hand,
                    unit_cost, source_quantity
             FROM inventory_layers
             WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
               AND source_type = 'goods_receipt' AND source_id = ?
             FOR UPDATE",
            [$layerId, $organizationId, $unitId, $receiptId]
        )->getRowArray();
        if (!$layer || $layer['source_quantity'] === null) {
            $this->db->transRollback();
            throw new RuntimeException('Lapisan stok sumber Goods Receipt tidak ditemukan.');
        }

        $quantity = round((float) $layer['source_quantity'], 3);
        if (
            $quantity <= 0
            || abs((float) $layer['quantity_on_hand'] - $quantity) > 0.0001
        ) {
            $this->db->transRollback();
            throw new RuntimeException('Goods Receipt tidak dapat dibatalkan karena stok dari lapisan penerimaan sudah digunakan atau dipindahkan.');
        }

        $balance = $this->db->query(
            'SELECT quantity_on_hand, quantity_available, quantity_reserved
             FROM inventory_balances
             WHERE organization_id = ? AND organization_unit_id = ?
               AND location_id = ? AND product_id = ? AND batch_id <=> ?
             FOR UPDATE',
            [
                $organizationId, $unitId, (int) $layer['location_id'],
                (int) $layer['product_id'],
                $layer['batch_id'] !== null ? (int) $layer['batch_id'] : null,
            ]
        )->getRowArray();
        if (
            !$balance
            || (float) $balance['quantity_reserved'] > 0.0001
            || (float) $balance['quantity_available'] + 0.0001 < $quantity
        ) {
            $this->db->transRollback();
            throw new RuntimeException('Goods Receipt tidak dapat dibatalkan karena saldo stok sedang dipesan atau tidak mencukupi.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('inventory_layers')
            ->where('id', $layerId)
            ->update(['quantity_on_hand' => 0, 'updated_at' => $now]);
        $this->db->query(
            "UPDATE inventory_balances
             SET quantity_on_hand = quantity_on_hand - ?,
                 quantity_available = quantity_available - ?,
                 unit_cost = COALESCE((
                    SELECT SUM(il.quantity_on_hand * il.unit_cost) / NULLIF(SUM(il.quantity_on_hand), 0)
                    FROM inventory_layers il
                    WHERE il.organization_id = ? AND il.organization_unit_id = ?
                      AND il.location_id = ? AND il.product_id = ?
                      AND il.batch_id <=> ?
                      AND il.quantity_on_hand > 0
                 ), 0),
                 updated_at = ?
             WHERE organization_id = ? AND organization_unit_id = ?
               AND location_id = ? AND product_id = ? AND batch_id <=> ?
               AND quantity_on_hand >= ? AND quantity_available >= ?",
            [
                $quantity, $quantity,
                $organizationId, $unitId, (int) $layer['location_id'],
                (int) $layer['product_id'],
                $layer['batch_id'] !== null ? (int) $layer['batch_id'] : null,
                $now,
                $organizationId, $unitId, (int) $layer['location_id'],
                (int) $layer['product_id'],
                $layer['batch_id'] !== null ? (int) $layer['batch_id'] : null,
                $quantity, $quantity,
            ]
        );
        if ($this->db->affectedRows() !== 1) {
            $this->db->transRollback();
            throw new RuntimeException('Saldo inventory berubah saat pembatalan Goods Receipt. Silakan ulangi.');
        }
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Pembalikan lapisan inventory Goods Receipt gagal.');
        }

        return [
            'quantity' => $quantity,
            'unit_cost' => (float) $layer['unit_cost'],
            'location_id' => (int) $layer['location_id'],
            'product_id' => (int) $layer['product_id'],
            'batch_id' => $layer['batch_id'] !== null ? (int) $layer['batch_id'] : null,
        ];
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
        float $unitCost,
        ?string $expiredAt = null
    ): void {
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertNonNegative($quantityOnHand, $unitCost);

        $quantity = round($quantityOnHand, 3);
        $cost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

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
            $organizationId, $unitId, $locationId, $productId, $batchId,
            $quantity, $quantity, $cost, $now, $now,
        ]);

        if ($result === false) {
            throw new RuntimeException('Gagal menyelaraskan saldo inventory per lokasi.');
        }

        // The valuation layers must reconcile to the same physical quantity as
        // inventory_balances; otherwise the next FIFO/FEFO issue can fail or
        // consume stock that no longer exists after an opname adjustment.
        $this->syncLayersToQuantity(
            $organizationId,
            $unitId,
            $locationId,
            $productId,
            $batchId,
            $quantity,
            $cost,
            $expiredAt,
            $now
        );
    }

    private function syncLayersToQuantity(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        ?int $batchId,
        float $targetQuantity,
        float $unitCost,
        ?string $expiredAt,
        string $now
    ): void {
        $layers = $this->db->query(
            'SELECT id, quantity_on_hand
             FROM inventory_layers
             WHERE organization_id = ?
               AND organization_unit_id = ?
               AND location_id = ?
               AND product_id = ?
               AND batch_id <=> ?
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

        if ($difference < -0.0005) {
            $remaining = abs($difference);
            foreach ($layers as $layer) {
                if ($remaining <= 0.0001) {
                    break;
                }

                $current = (float) $layer['quantity_on_hand'];
                $reduction = min($remaining, $current);
                $this->db->query(
                    'UPDATE inventory_layers SET quantity_on_hand = ?, updated_at = ? WHERE id = ?',
                    [max(0, round($current - $reduction, 3)), $now, (int) $layer['id']]
                );
                $remaining -= $reduction;
            }

            if ($remaining > 0.0005) {
                throw new RuntimeException('Gagal menyelaraskan layer valuasi setelah stock opname.');
            }
        } elseif ($difference > 0.0005) {
            $this->db->query(
                'INSERT INTO inventory_layers
                 (organization_id, organization_unit_id, location_id, product_id,
                  batch_id, quantity_on_hand, unit_cost, received_at, expired_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $organizationId, $unitId, $locationId, $productId, $batchId,
                    $difference, $unitCost, $now, $expiredAt, $now, $now
                ]
            );
        }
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
