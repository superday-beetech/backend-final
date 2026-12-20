<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Stock;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use Modules\Core\Exceptions\InsufficientStockException;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\Support\InventoryIssueStrategyResolver;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleLogger;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Alokasi stok penjualan.
 *
 * Body identik 100% dengan SalesService::allocateStock().
 *
 * Mengikuti kebijakan inventory:
 * - tanpa tracking → memakai saldo/layer NULL
 * - lot/serial → mengikuti FIFO atau FEFO
 *
 * Batch dikunci bertahap (BATCH_LOCK_CHUNK) agar produk dengan banyak lot
 * tidak mengunci seluruh identitas sekaligus.
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (via SalePoster), dan hanya setelah item di-usort
 * deterministik (product_id, lalu id) oleh pemanggil.
 */
final class StockAllocator
{
    private const EPSILON = 0.000001;
    private const BATCH_LOCK_CHUNK = 20;

    private BaseConnection $db;
    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;
    private SaleClock $clock;
    private SaleLogger $logger;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        InventoryBalanceService $inventoryBalances,
        InventoryPolicyService $inventoryPolicies,
        SaleClock $clock,
        SaleLogger $logger,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->inventoryBalances = $inventoryBalances;
        $this->inventoryPolicies = $inventoryPolicies;
        $this->clock = $clock;
        $this->logger = $logger;
        $this->validator = $validator;
    }

    /**
     * Alokasi stok untuk satu item penjualan.
     *
     * Body identik dengan SalesService::allocateStock().
     */
    public function allocate(
        array $sale,
        array $item,
        int $userId
    ): void {
        $saleId = (int) $sale['id'];
        $productId = (int) $item['product_id'];

        $conversionFactor = (float) $item['conversion_factor'];
        $originalQuantity = round((float) $item['quantity'], 3);
        $originalQuantityBase = round(
            (float) $item['quantity_base'],
            3
        );

        if (
            !is_finite($conversionFactor)
            || $conversionFactor <= 0
            || $originalQuantity <= 0
            || $originalQuantityBase <= 0
        ) {
            throw new RuntimeException(
                'Data kuantitas atau konversi item tidak valid.'
            );
        }

        $expectedBase = round(
            $originalQuantity * $conversionFactor,
            3
        );

        if (abs($originalQuantityBase - $expectedBase) > 0.001) {
            throw new RuntimeException(
                'Kuantitas penjualan dan satuan dasar tidak konsisten.'
            );
        }

        $movementDate = (new DateTimeImmutable(
            (string) $sale['sale_date']
        ))->format('Y-m-d H:i:s');

        $today = $this->clock->today();

        $remainingQuantity = $originalQuantity;

        $originalDiscount = round(
            (float) $item['discount_amount'],
            2
        );

        $originalSubtotal = round(
            (float) $item['subtotal'],
            2
        );

        $originalGross = round(
            $originalSubtotal + $originalDiscount,
            2
        );

        $expectedGross = round(
            $originalQuantity * (float) $item['unit_price'],
            2
        );

        if (abs($originalGross - $expectedGross) > 0.001) {
            throw new RuntimeException(
                'Nilai bruto item tidak konsisten.'
            );
        }

        if (
            $originalDiscount < 0
            || $originalSubtotal < 0
            || $originalDiscount > $originalGross
        ) {
            throw new RuntimeException(
                'Nilai diskon atau subtotal item tidak valid.'
            );
        }

        $remainingGross = $originalGross;
        $remainingDiscount = $originalDiscount;

        $firstAllocation = true;
        $now = $this->clock->nowString();

        $saleUnitId = (int) ($sale['organization_unit_id'] ?? 0);
        $saleOrgId = (int) ($sale['organization_id'] ?? 0);

        if ($saleUnitId < 1 || $saleOrgId < 1) {
            throw new RuntimeException('Transaksi tidak memiliki unit asal.');
        }

        $saleLocationId = (int) ($sale['location_id'] ?? 0);
        $locationId = $saleLocationId > 0
            ? $this->inventoryBalances->resolveLocationId(
                $saleOrgId,
                $saleUnitId,
                $saleLocationId
            )
            : $this->inventoryBalances->resolveDefaultLocationId(
                $saleOrgId,
                $saleUnitId
            );

        // Resolve generic inventory policy before choosing the allocation path.
        $inventoryPolicy = $this->inventoryPolicies->resolve(
            $saleOrgId,
            $saleUnitId,
            $productId
        );

        if (!$inventoryPolicy['stock_managed']) {
            return;
        }

        if ($inventoryPolicy['tracking_method'] === 'none') {
            $balance = $this->db->query(
                'SELECT quantity_available, unit_cost
                 FROM inventory_balances
                 WHERE organization_id = ?
                   AND organization_unit_id = ?
                   AND location_id = ?
                   AND product_id = ?
                   AND batch_key = 0
                 FOR UPDATE',
                [$saleOrgId, $saleUnitId, $locationId, $productId]
            )->getRowArray();

            if (
                $balance === null
                || (float) $balance['quantity_available'] + self::EPSILON < $originalQuantityBase
            ) {
                throw new InsufficientStockException($productId);
            }

            $issueMethod = InventoryIssueStrategyResolver::resolve($inventoryPolicy['issue_strategy']);

            $consumedLayers = $this->inventoryBalances->consumeInventory(
                $saleOrgId,
                $saleUnitId,
                $locationId,
                $productId,
                null,
                $originalQuantityBase,
                $issueMethod,
                $inventoryPolicy['costing_method']
            );

            $layerCost = 0.0;
            foreach ($consumedLayers as $layer) {
                $layerCost += (float) $layer['total_cost'];
            }

            $unitCostBase = $inventoryPolicy['costing_method'] === 'weighted_average'
                ? (float) $balance['unit_cost']
                : ($originalQuantityBase > 0 ? $layerCost / $originalQuantityBase : 0.0);

            $updated = $this->db->table('sale_items')
                ->where('id', (int) $item['id'])
                ->where('sale_id', $saleId)
                ->update([
                    'batch_id'   => null,
                    'unit_cost'  => round($unitCostBase * $conversionFactor, 6),
                    'updated_at' => $now,
                ]);

            if (!$updated || $this->db->affectedRows() !== 1) {
                throw new RuntimeException('Gagal menyimpan HPP item tanpa tracking.');
            }

            $movementInserted = $this->db->table('stock_movements')->insert([
                'product_id'           => $productId,
                'organization_id'      => $saleOrgId,
                'organization_unit_id' => $saleUnitId,
                'location_id'          => $locationId,
                'batch_id'             => null,
                'movement_date'        => $movementDate,
                'movement_type'        => 'out',
                'reference_type'       => 'sale',
                'reference_id'         => $saleId,
                'quantity_in'          => 0,
                'quantity_out'         => $originalQuantityBase,
                'unit_cost'            => round($unitCostBase, 6),
                'notes'                => 'Penjualan POS ' . $sale['sale_number'],
                'created_by'           => $userId,
                'created_at'           => $now,
            ]);

            if (!$movementInserted) {
                throw new RuntimeException('Gagal mencatat mutasi penjualan produk tanpa tracking.');
            }
            $this->recordLayerConsumptions($consumedLayers, (int) $this->db->insertID());

            return;
        }

        if ($inventoryPolicy['issue_strategy'] === 'manual') {
            throw new RuntimeException('Alokasi manual lot/serial belum tersedia pada checkout POS; gunakan strategi FIFO atau FEFO.');
        }

        $isFefo = $inventoryPolicy['issue_strategy'] === 'fefo';
        $allocationKeySql = $isFefo
            ? "COALESCE(pb.expired_at, '9999-12-31')"
            : "COALESCE(pb.created_at, '1000-01-01 00:00:00')";
        $cursorKey = $isFefo ? '1000-01-01' : '1000-01-01 00:00:00';
        $cursorId = 0;

        // Location-level balances are the source of sellable stock.
        // Batches without a balance at this location are not allocatable.

        while ($remainingQuantity > self::EPSILON) {
            // Kunci satu potongan batch berikutnya sesuai urutan FEFO/FIFO.
            $batches = $this->db->query(
                "SELECT
                    pb.*,
                    {$allocationKeySql} AS allocation_key,
                    ib.quantity_available AS location_quantity_available,
                    COALESCE(ib.unit_cost, pb.unit_cost, 0) AS location_unit_cost
                FROM product_batches pb
                INNER JOIN inventory_balances ib
                    ON ib.organization_id = pb.organization_id
                   AND ib.organization_unit_id = pb.organization_unit_id
                   AND ib.location_id = ?
                   AND ib.product_id = pb.product_id
                   AND ib.batch_id = pb.id
                WHERE pb.product_id = ?
                  AND pb.organization_id = ?
                  AND pb.organization_unit_id = ?
                  AND pb.status = 'available'
                  AND pb.quantity_remaining > 0
                  AND ib.quantity_available > 0
                  AND (pb.expired_at IS NULL OR pb.expired_at >= ?)
                  AND (
                        {$allocationKeySql} > ?
                        OR (
                            {$allocationKeySql} = ?
                            AND pb.id > ?
                        )
                  )
                ORDER BY allocation_key ASC, pb.id ASC
                LIMIT " . self::BATCH_LOCK_CHUNK . "
                FOR UPDATE",
                [$locationId, $productId, $saleOrgId, $saleUnitId, $today, $cursorKey, $cursorKey, $cursorId]
            )->getResultArray();

            if ($batches === []) {
                break;
            }

            foreach ($batches as $batch) {
                // Kursor selalu maju, termasuk untuk batch yang dilewati,
                // sehingga potongan berikutnya tidak membaca ulang batch ini.
                $cursorKey = (string) $batch['allocation_key'];
                $cursorId = (int) $batch['id'];

                if ($remainingQuantity <= self::EPSILON) {
                    break;
                }

                $availableBase = round(
                    (float) $batch['location_quantity_available'],
                    3
                );

                if ($availableBase <= 0) {
                    continue;
                }

                $maxSaleQuantity = floor(
                    (
                        ($availableBase / $conversionFactor)
                        + self::EPSILON
                    ) * 1000
                ) / 1000;

                if ($maxSaleQuantity <= 0) {
                    continue;
                }

                $allocated = round(
                    min($remainingQuantity, $maxSaleQuantity),
                    3
                );

                if ($allocated <= 0) {
                    continue;
                }

                $allocatedBase = round(
                    $allocated * $conversionFactor,
                    3
                );

                if (
                    $allocatedBase <= 0
                    || $allocatedBase > $availableBase + self::EPSILON
                ) {
                    throw new RuntimeException(
                        'Kuantitas alokasi batch tidak valid.'
                    );
                }

                $isLastAllocation = (
                    abs($allocated - $remainingQuantity) < self::EPSILON
                );

                if ($isLastAllocation) {
                    $allocatedGross = $remainingGross;
                    $allocatedDiscount = $remainingDiscount;
                } else {
                    $allocatedGross = round(
                        $originalGross
                        * ($allocated / $originalQuantity),
                        2
                    );

                    $allocatedGross = min(
                        $allocatedGross,
                        $remainingGross
                    );

                    $allocatedDiscount = round(
                        $originalDiscount
                        * ($allocated / $originalQuantity),
                        2
                    );

                    $allocatedDiscount = min(
                        $allocatedDiscount,
                        $remainingDiscount
                    );
                }

                $allocatedSubtotal = round(
                    $allocatedGross - $allocatedDiscount,
                    2
                );

                if (
                    $allocatedGross < 0
                    || $allocatedDiscount < 0
                    || $allocatedSubtotal < 0
                ) {
                    throw new RuntimeException(
                        'Nilai hasil alokasi penjualan tidak valid.'
                    );
                }

                if (
                    $inventoryPolicy['tracking_method'] === 'serial'
                    && (
                        empty($batch['serial_number'])
                        || abs($allocatedBase - 1.0) > self::EPSILON
                    )
                ) {
                    throw new RuntimeException('Penjualan serial harus mengalokasikan tepat satu unit untuk setiap nomor serial.');
                }

                $unitCost = $this->validator->numericValue(
                    $batch['unit_cost'],
                    'Harga pokok batch'
                );

                // Conditional update mencegah stok menjadi negatif.
                $updated = $this->db->table('product_batches')
                    ->where('id', (int) $batch['id'])
                    ->where('organization_id', $saleOrgId)
                    ->where('organization_unit_id', $saleUnitId)
                    ->where('status', 'available')
                    ->where('quantity_remaining >=', $allocatedBase)
                    ->update([
                        'quantity_remaining' => round(
                            (float) $batch['quantity_remaining'] - $allocatedBase,
                            3
                        ),
                        'updated_at' => $now,
                    ]);

                if (!$updated || $this->db->affectedRows() !== 1) {
                    throw new RuntimeException(
                        "Gagal memperbarui stok batch ID {$batch['id']}."
                    );
                }

                $issueMethod = InventoryIssueStrategyResolver::resolve($inventoryPolicy['issue_strategy']);
                $consumedLayers = $this->inventoryBalances->consumeInventory(
                    $saleOrgId,
                    $saleUnitId,
                    $locationId,
                    $productId,
                    (int) $batch['id'],
                    $allocatedBase,
                    $issueMethod,
                    $inventoryPolicy['costing_method']
                );
                $consumedCost = 0.0;
                foreach ($consumedLayers as $consumedLayer) {
                    $consumedCost += (float) ($consumedLayer['total_cost'] ?? 0);
                }
                $unitCost = $inventoryPolicy['costing_method'] === 'weighted_average'
                    ? (float) $batch['location_unit_cost']
                    : ($allocatedBase > 0 ? $consumedCost / $allocatedBase : 0.0);
                if (!is_finite($unitCost) || $unitCost < 0) {
                    throw new RuntimeException('HPP hasil konsumsi lapisan persediaan tidak valid.');
                }

                $allocatedItem = [
                    'sale_id'           => $saleId,
                    'product_id'        => $productId,
                    'batch_id'          => (int) $batch['id'],
                    'unit_id'           => (int) $item['unit_id'],
                    'conversion_factor' => $conversionFactor,
                    'quantity'          => $allocated,
                    // quantity_base dihitung otomatis oleh database (generated column).
                    'unit_price'        => (float) $item['unit_price'],
                    'discount_amount'   => $allocatedDiscount,
                    'subtotal'          => $allocatedSubtotal,
                    'unit_cost'         => round(
                        $unitCost * $conversionFactor,
                        6
                    ),
                    'notes'             => $item['notes'] ?? null,
                    'updated_at'        => $now,
                ];

                if ($firstAllocation) {
                    $updated = $this->db->table('sale_items')
                        ->where('id', (int) $item['id'])
                        ->where('sale_id', $saleId)
                        ->update($allocatedItem);

                    if (!$updated || $this->db->affectedRows() !== 1) {
                        throw new RuntimeException(
                            'Gagal memperbarui item hasil alokasi stok.'
                        );
                    }

                    $firstAllocation = false;
                } else {
                    $allocatedItem['created_at'] = $now;

                    $inserted = $this->db->table('sale_items')
                        ->insert($allocatedItem);

                    if (!$inserted) {
                        throw new RuntimeException(
                            'Gagal menyimpan item hasil pemecahan batch.'
                        );
                    }
                }

                $movementInserted = $this->db
                    ->table('stock_movements')
                    ->insert([
                        'product_id'           => $productId,
                        'organization_id'      => $saleOrgId,
                        'organization_unit_id' => $saleUnitId,
                        'location_id'          => $locationId,
                        'batch_id'             => (int) $batch['id'],
                        'movement_date'        => $movementDate,
                        'movement_type'        => 'out',
                        'reference_type'       => 'sale',
                        'reference_id'         => $saleId,
                        'quantity_in'          => 0,
                        'quantity_out'         => $allocatedBase,
                        'unit_cost'            => $unitCost,
                        'notes'                => 'Penjualan POS ' . $sale['sale_number'],
                        'created_by'           => $userId,
                        'created_at'           => $now,
                    ]);

                if (!$movementInserted) {
                    throw new RuntimeException(
                        'Gagal mencatat pergerakan stok.'
                    );
                }
                $this->recordLayerConsumptions($consumedLayers, (int) $this->db->insertID());

                if (($inventoryPolicy['tracking_method'] ?? null) === 'serial') {
                    $serialUpdated = $this->db->table('inventory_serials')
                        ->where('organization_id', $saleOrgId)
                        ->where('organization_unit_id', $saleUnitId)
                        ->where('product_id', $productId)
                        ->where('batch_id', (int) $batch['id'])
                        ->where('location_id', $locationId)
                        ->where('status', 'in_stock')
                        ->update(['status' => 'sold', 'location_id' => null]);

                    if (!$serialUpdated || $this->db->affectedRows() !== 1) {
                        throw new RuntimeException('Identitas serial tidak ditemukan atau sudah berubah saat penjualan diposting.');
                    }
                }

                $remainingQuantity = round(
                    $remainingQuantity - $allocated,
                    3
                );

                $remainingGross = round(
                    $remainingGross - $allocatedGross,
                    2
                );

                $remainingDiscount = round(
                    $remainingDiscount - $allocatedDiscount,
                    2
                );
            }
        }

        if ($remainingQuantity > self::EPSILON) {
            $this->logger->event('stock.insufficient', [
                'sale_id'    => $saleId,
                'product_id' => $productId,
                'short_by'   => $remainingQuantity,
            ], 'warning');

            throw new InsufficientStockException($productId);
        }

        if (
            abs($remainingGross) > 0.001
            || abs($remainingDiscount) > 0.001
        ) {
            throw new RuntimeException(
                'Alokasi nilai penjualan tidak konsisten.'
            );
        }
    }

    /**
     * Persist exact valuation layers consumed by a stock movement.
     * Called inside the sale-posting transaction after stock_movements insert.
     */
    private function recordLayerConsumptions(array $layers, int $stockMovementId): void
    {
        if ($stockMovementId < 1) {
            throw new RuntimeException('ID mutasi stok tidak valid untuk pencatatan layer.');
        }

        foreach ($layers as $layer) {
            $quantity = round((float) ($layer['quantity'] ?? 0), 3);
            $unitCost = round((float) ($layer['unit_cost'] ?? 0), 6);
            $layerId = (int) ($layer['layer_id'] ?? 0);

            if ($layerId < 1 || $quantity <= 0 || !is_finite($unitCost) || $unitCost < 0) {
                throw new RuntimeException('Detail konsumsi layer inventory tidak valid.');
            }

            $inserted = $this->db->table('inventory_layer_consumptions')->insert([
                'layer_id' => $layerId,
                'stock_movement_id' => $stockMovementId,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'created_at' => $this->clock->nowString(),
            ]);

            if (!$inserted) {
                throw new RuntimeException('Gagal mencatat detail konsumsi layer inventory.');
            }
        }
    }
}
