<?php

declare(strict_types=1);

namespace Modules\\Inventory\\Services;

use CodeIgniter\\Database\\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Generic location inventory ledger.
 *
 * inventory_balances is the authoritative quantity/reservation projection.
 * inventory_layers is the cost/receipt layer ledger used for FIFO/FEFO issue
 * allocation. A NULL batch_id represents products without lot tracking.
 */
final class InventoryBalanceService
{
    public const METHOD_FIFO = 'FIFO';
    public const METHOD_FEFO = 'FEFO';
    public const METHOD_MANUAL = 'MANUAL';
    public const METHOD_LIFO = 'LIFO';

    private InventoryPolicyService $policies;

    public function __construct(private BaseConnection $db)
    {
        $this->policies = new InventoryPolicyService($db);
    }

    public function resolvePolicy(int $organizationId, int $unitId, int $productId): array
    {
        return $this->policies->resolve($organizationId, $unitId, $productId);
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
     * Receive stock and create one immutable receipt/cost layer.
     * Pass NULL for batchId when the product uses no lot tracking.
     */
    public function receiveInventory(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        ?int $batchId,
        float $quantity,
        float $unitCost,
        string $receivedAt,
        ?string $expiredAt = null,
        ?string $costingMethod = null
    ): void {
        $batchId = $this->normalizeBatchId($batchId);
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertPositiveQuantity($quantity);
        $this->assertNonNegativeCost($unitCost);
        $this->assertDateTime($receivedAt);

        if ($expiredAt !== null && !$this->isValidDate($expiredAt)) {
            throw new InvalidArgumentException('Tanggal kedaluwarsa tidak valid.');
        }

        $policy = $this->resolvePolicy($organizationId, $unitId, $productId);
        $costingMethod = strtolower(trim($costingMethod ?? $policy['costing_method']));
        if ($policy['requires_expiry']) {
            if ($batchId === null || $expiredAt === null || $expiredAt < date('Y-m-d')) {
                throw new InvalidArgumentException('Produk ini mewajibkan lot/serial dengan tanggal kedaluwarsa yang masih berlaku.');
            }
        }
        if (!in_array($costingMethod, ['fifo', 'weighted_average'], true)) {
            throw new InvalidArgumentException('Metode costing inventory tidak didukung.');
        }

        $this->assertBatchIdentity($organizationId, $unitId, $productId, $batchId);

        $quantity = round($quantity, 3);
        $unitCost = round($unitCost, 6);
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->query(
                'INSERT INTO inventory_layers
                    (organization_id, organization_unit_id, location_id, product_id,
                     batch_id, quantity_on_hand, unit_cost, received_at, expired_at,
                     created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $organizationId, $unitId, $locationId, $productId,
                    $batchId, $quantity, $unitCost, $receivedAt, $expiredAt, $now, $now,
                ]
            );

            $costExpression = $costingMethod === 'weighted_average'
                ? 'unit_cost = CASE
                    WHEN (quantity_on_hand + new_data.quantity_on_hand) > 0
                    THEN ((quantity_on_hand * unit_cost)
                        + (new_data.quantity_on_hand * new_data.unit_cost))
                        / (quantity_on_hand + new_data.quantity_on_hand)
                    ELSE new_data.unit_cost END'
                : 'unit_cost = CASE WHEN quantity_on_hand <= 0
                    THEN new_data.unit_cost ELSE unit_cost END';

            $this->db->query(
                'INSERT INTO inventory_balances
                    (organization_id, organization_unit_id, location_id, product_id,
                     batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                     unit_cost, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?) AS new_data
                 ON DUPLICATE KEY UPDATE
                    ' . $costExpression . ',
                    quantity_on_hand = quantity_on_hand + new_data.quantity_on_hand,
                    quantity_available = quantity_available + new_data.quantity_available,
                    updated_at = new_data.updated_at',
                [
                    $organizationId, $unitId, $locationId, $productId,
                    $batchId, $quantity, $quantity, $unitCost, $now, $now,
                ]
            );

            $this->assertTransaction();
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Consume available stock from one lot identity. NULL batchId explicitly means
     * the product's non-lot balance. Strategy controls issue order; costing remains separate.
     *
     * @return array<int, array{layer_id:int,batch_id:?int,quantity:float,unit_cost:float,total_cost:float}>
     */
    public function consumeInventory(
        int $organizationId,
        int $unitId,
        int $locationId,
        int $productId,
        ?int $batchId,
        float $quantityToConsume,
        ?string $issueStrategy = null
    ): array {
        $batchId = $this->normalizeBatchId($batchId);
        $this->assertIdentity($organizationId, $unitId, $locationId, $productId, $batchId);
        $this->assertPositiveQuantity($quantityToConsume);

        $policy = $this->resolvePolicy($organizationId, $unitId, $productId);
        $issueStrategy = strtoupper(trim($issueStrategy ?? $policy['issue_strategy']));
        if (!in_array($issueStrategy, [
            self::METHOD_FIFO,
            self::METHOD_FEFO,
            self::METHOD_MANUAL,
            self::METHOD_LIFO,
        ], true)) {
            throw new InvalidArgumentException('Strategi pengeluaran inventory tidak didukung.');
        }
        if ($issueStrategy === self::METHOD_MANUAL && $batchId === null) {
            throw new InvalidArgumentException('Strategi manual wajib menentukan batch/lot.');
        }

        $quantityToConsume = round($quantityToConsume, 3);
        $this->db->transBegin();

        try {
            $balanceBuilder = $this->db->table('inventory_balances')
                ->where('organization_id', $organizationId)
                ->where('organization_unit_id', $unitId)
                ->where('location_id', $locationId)
                ->where('product_id', $productId);

            if ($batchId !== null) {
                $balanceBuilder->where('batch_id', $batchId);
            } else {
                $balanceBuilder->where('batch_id', null);
            }

            $balances = $balanceBuilder->orderBy('batch_id', 'ASC')->get()->getResultArray();
            // Lock the same balance rows in deterministic order before touching layers.
            if ($balances !== []) {
                $lockSql = 'SELECT id, batch_id, quantity_on_hand, quantity_reserved, quantity_available
                    FROM inventory_balances
                    WHERE organization_id = ? AND organization_unit_id = ?
                      AND location_id = ? AND product_id = ?';
                $params = [$organizationId, $unitId, $locationId, $productId];
                if ($batchId !== null) {
                    $lockSql .= ' AND batch_id = ?';
                    $params[] = $batchId;
                } else {
                    $lockSql .= ' AND batch_id IS NULL';
                }
                $lockSql .= ' ORDER BY batch_id ASC FOR UPDATE';
                $balances = $this->db->query($lockSql, $params)->getResultArray();
            }

            $availableByBatch = [];
            $totalAvailable = 0.0;
            foreach ($balances as $balance) {
                $key = (string) ($balance['batch_id'] ?? 'none');
                $availableByBatch[$key] = (float) $balance['quantity_available'];
                $totalAvailable += (float) $balance['quantity_available'];
            }

            if ($totalAvailable + 0.0005 < $quantityToConsume) {
                throw new RuntimeException(
                    'Stok tersedia tidak mencukupi. Tersedia: '
                    . number_format($totalAvailable, 3, '.', '')
                    . ', diminta: ' . number_format($quantityToConsume, 3, '.', '') . '.'
                );
            }

            $weightedAverageCost = null;

            if ($policy['costing_method'] === 'weighted_average') {
                $this->db->query(
                    'SELECT id FROM inventory_balances
                     WHERE organization_id = ? AND organization_unit_id = ?
                       AND location_id = ? AND product_id = ?
                     ORDER BY batch_id ASC FOR UPDATE',
                    [$organizationId, $unitId, $locationId, $productId]
                )->getResultArray();

                $average = $this->db->query(
                    'SELECT
                        CASE WHEN SUM(quantity_on_hand) > 0
                            THEN SUM(quantity_on_hand * unit_cost) / SUM(quantity_on_hand)
                            ELSE 0 END AS average_unit_cost
                     FROM inventory_balances
                     WHERE organization_id = ? AND organization_unit_id = ?
                       AND location_id = ? AND product_id = ?',
                    [$organizationId, $unitId, $locationId, $productId]
                )->getRowArray();
                $weightedAverageCost = (float) ($average['average_unit_cost'] ?? 0);
            }

            $layerSql = 'SELECT id, batch_id, quantity_on_hand, unit_cost, received_at, expired_at
                FROM inventory_layers
                WHERE organization_id = ? AND organization_unit_id = ?
                  AND location_id = ? AND product_id = ? AND quantity_on_hand > 0';
            $params = [$organizationId, $unitId, $locationId, $productId];
            if ($batchId !== null) {
                $layerSql .= ' AND batch_id = ?';
                $params[] = $batchId;
            } else {
                $layerSql .= ' AND batch_id IS NULL';
            }

            $orderBy = match ($issueStrategy) {
                self::METHOD_FIFO => 'received_at ASC, id ASC',
                self::METHOD_FEFO => 'expired_at IS NULL ASC, expired_at ASC, received_at ASC, id ASC',
                self::METHOD_LIFO => 'received_at DESC, id DESC',
                self::METHOD_MANUAL => 'received_at ASC, id ASC',
            };
            if ($issueStrategy === self::METHOD_FEFO || $policy['requires_expiry']) {
                $layerSql .= $policy['requires_expiry']
                    ? ' AND expired_at IS NOT NULL AND expired_at >= CURDATE()'
                    : ' AND (expired_at IS NULL OR expired_at >= CURDATE())';
            }
            $layerSql .= ' ORDER BY ' . $orderBy . ' FOR UPDATE';

            $layers = $this->db->query($layerSql, $params)->getResultArray();
            $remaining = $quantityToConsume;
            $consumed = [];
            $now = date('Y-m-d H:i:s');

            foreach ($layers as $layer) {
                if ($remaining <= 0.0005) {
                    break;
                }

                $layerBatchId = $layer['batch_id'] === null ? null : (int) $layer['batch_id'];
                $key = (string) ($layerBatchId ?? 'none');
                $available = (float) ($availableByBatch[$key] ?? 0);
                if ($available <= 0.0005) {
                    continue;
                }

                $layerQuantity = (float) $layer['quantity_on_hand'];
                $take = round(min($remaining, $layerQuantity, $available), 3);
                if ($take <= 0) {
                    continue;
                }

                $updatedLayer = $this->db->query(
                    'UPDATE inventory_layers
                     SET quantity_on_hand = quantity_on_hand - ?, updated_at = ?
                     WHERE id = ? AND quantity_on_hand >= ?',
                    [$take, $now, (int) $layer['id'], $take]
                );
                if ($updatedLayer === false || $this->db->affectedRows() !== 1) {
                    throw new RuntimeException('Layer inventory berubah saat proses pengeluaran. Silakan ulangi.');
                }

                $updatedBalance = $this->db->query(
                    'UPDATE inventory_balances
                     SET quantity_on_hand = quantity_on_hand - ?,
                         quantity_available = quantity_available - ?,
                         updated_at = ?
                     WHERE organization_id = ? AND organization_unit_id = ?
                       AND location_id = ? AND product_id = ?
                       AND batch_id <=> ? AND quantity_available >= ?',
                    [
                        $take, $take, $now, $organizationId, $unitId,
                        $locationId, $productId, $layerBatchId, $take,
                    ]
                );
                if ($updatedBalance === false || $this->db->affectedRows() !== 1) {
                    throw new RuntimeException('Saldo inventory berubah saat proses pengeluaran. Silakan ulangi.');
                }

                $unitCost = $weightedAverageCost !== null
                    ? $weightedAverageCost
                    : (float) $layer['unit_cost'];
                $consumed[] = [
                    'layer_id' => (int) $layer['id'],
                    'batch_id' => $layerBatchId,
                    'quantity' => $take,
                    'unit_cost' => $unitCost,
                    'layer_unit_cost' => (float) $layer['unit_cost'],
                    'total_cost' => round($take * $unitCost, 6),
                    'received_at' => (string) $layer['received_at'],
                    'expired_at' => $layer['expired_at'] !== null ? (string) $layer['expired_at'] : null,
                ];

                $availableByBatch[$key] = $available - $take;
                $remaining = round($remaining - $take, 3);
            }

            if ($remaining > 0.0005) {
                throw new RuntimeException(
                    'Layer persediaan tidak seimbang dengan saldo tersedia. Kekurangan layer: '
                    . number_format($remaining, 3, '.', '') . '.'
                );
            }

            $this->assertTransaction();
            $this->db->transCommit();

            return $consumed;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Reconcile one balance identity after a stock count. Differences are
     * represented by adjustment receipt/issue layers, never by silently
     * overwriting or deleting valuation history.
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

        $this->db->transBegin();
        try {
            $balance = $this->db->query(
                'SELECT quantity_on_hand, quantity_reserved
                 FROM inventory_balances
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND location_id = ? AND product_id = ? AND batch_id <=> ?
                 FOR UPDATE',
                [$organizationId, $unitId, $locationId, $productId, $batchId]
            )->getRowArray();

            $current = (float) ($balance['quantity_on_hand'] ?? 0);
            $reserved = (float) ($balance['quantity_reserved'] ?? 0);
            $target = round($quantityOnHand, 3);
            $difference = round($target - $current, 3);

            if ($target + 0.0005 < $reserved) {
                throw new RuntimeException('Jumlah fisik tidak boleh lebih kecil dari stok yang sedang direservasi.');
            }

            if ($difference > 0.0005) {
                $this->receiveInventory(
                    $organizationId, $unitId, $locationId, $productId,
                    $batchId, $difference, $unitCost, date('Y-m-d H:i:s')
                );
            } elseif ($difference < -0.0005) {
                $this->consumeInventory(
                    $organizationId, $unitId, $locationId, $productId,
                    $batchId, abs($difference), self::METHOD_FIFO
                );
            } elseif ($balance === null) {
                $now = date('Y-m-d H:i:s');
                $this->db->query(
                    'INSERT INTO inventory_balances
                        (organization_id, organization_unit_id, location_id, product_id,
                         batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                         unit_cost, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)',
                    [$organizationId, $unitId, $locationId, $productId, $batchId, $unitCost, $now, $now]
                );
            }

            $this->assertTransaction();
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function assertBatchIdentity(
        int $organizationId,
        int $unitId,
        int $productId,
        ?int $batchId
    ): void {
        if ($batchId === null) {
            return;
        }

        $batch = $this->db->table('product_batches')
            ->select('id')
            ->where('id', $batchId)
            ->where('product_id', $productId)
            ->where('organization_id', $organizationId)
            ->where('organization_unit_id', $unitId)
            ->get()->getRowArray();

        if ($batch === null) {
            throw new RuntimeException('Batch/lot tidak ditemukan pada organisasi dan unit aktif.');
        }
    }

    private function normalizeBatchId(?int $batchId): ?int
    {
        return $batchId !== null && $batchId > 0 ? $batchId : null;
    }

    private function assertIdentity(
        int $orgId,
        int $unitId,
        int $locId,
        int $prodId,
        ?int $batchId
    ): void {
        if ($orgId < 1 || $unitId < 1 || $locId < 1 || $prodId < 1 || ($batchId !== null && $batchId < 1)) {
            throw new InvalidArgumentException('Identitas saldo inventory tidak valid.');
        }
    }

    private function assertPositiveQuantity(float $quantity): void
    {
        if (!is_finite($quantity) || $quantity <= 0) {
            throw new InvalidArgumentException('Kuantitas inventory harus lebih besar dari nol.');
        }
    }

    private function assertNonNegative(float $quantity, float $unitCost): void
    {
        if (!is_finite($quantity) || $quantity < 0 || !is_finite($unitCost) || $unitCost < 0) {
            throw new InvalidArgumentException('Kuantitas atau biaya saldo inventory tidak valid.');
        }
    }

    private function assertNonNegativeCost(float $unitCost): void
    {
        if (!is_finite($unitCost) || $unitCost < 0) {
            throw new InvalidArgumentException('Biaya inventory tidak valid.');
        }
    }

    private function assertDateTime(string $value): void
    {
        $date = strtotime($value);
        if ($date === false) {
            throw new InvalidArgumentException('Tanggal penerimaan inventory tidak valid.');
        }
    }

    private function isValidDate(string $value): bool
    {
        $date = \\DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function assertTransaction(): void
    {
        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Transaksi inventory gagal.');
        }
    }
}
