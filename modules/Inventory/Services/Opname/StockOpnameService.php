<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Opname;

use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\Notifications\NotificationService;
use Modules\Inventory\Models\ProductBatchModel;
use Modules\Inventory\Models\StockMovementModel;
use Modules\Inventory\Models\StockOpnameModel;
use Modules\Inventory\Models\StockOpnameItemModel;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\Support\InventoryIssueStrategyResolver;
use Modules\Accounting\Services\AccountingService;
use Modules\Inventory\Services\InventoryScopeService;
use Modules\Inventory\Services\Support\InventoryTenantContext;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;

class StockOpnameService
{
    use InventoryValidationHelpers;

    protected $db;

    protected ProductBatchModel $productBatchModel;
    protected StockMovementModel $stockMovementModel;
    protected StockOpnameModel $stockOpnameModel;
    protected StockOpnameItemModel $stockOpnameItemModel;
    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;
    private InventoryTenantContext $tenant;
    private InventoryScopeService $scope;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->productBatchModel = new ProductBatchModel();
        $this->stockMovementModel = new StockMovementModel();
        $this->stockOpnameModel = new StockOpnameModel();
        $this->stockOpnameItemModel = new StockOpnameItemModel();
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->inventoryPolicies = new InventoryPolicyService($this->db);
        $this->tenant = new InventoryTenantContext();
        $this->scope = new InventoryScopeService($this->db);

    }

    public function getOpnames(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $tenant = $this->tenant->current();

        $builder = $this->db->table('stock_opnames so')
            ->select('so.*, l.location_code, l.location_name')
            ->join(
                'inventory_locations l',
                'l.id = so.location_id'
                    . ' AND l.organization_id = so.organization_id'
                    . ' AND l.organization_unit_id = so.organization_unit_id',
                'left',
                false
            )
            ->where('so.organization_id', $tenant['organization_id'])
            ->where('so.organization_unit_id', $tenant['organization_unit_id']);

        if (!empty($filters['location_id'])) {
            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $builder->where('so.location_id', $locationId);
        }

        if (!empty($filters['status'])) {
            $builder->where('so.status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $builder->like('so.opname_number', trim((string) $filters['search']));
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $items = $builder
            ->orderBy('opname_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        return [
            'items' => $items,
            'pagination' => $this->paginationData(
                $page,
                $perPage,
                $total
            ),
        ];
    }

    public function getOpnameDetail(int $id): array
    {
        $tenant = $this->tenant->current();

        $opname = $this->db->table('stock_opnames so')
            ->select('so.*, l.location_code, l.location_name')
            ->join(
                'inventory_locations l',
                'l.id = so.location_id'
                    . ' AND l.organization_id = so.organization_id'
                    . ' AND l.organization_unit_id = so.organization_unit_id',
                'left',
                false
            )
            ->where('so.organization_id', $tenant['organization_id'])
            ->where('so.organization_unit_id', $tenant['organization_unit_id'])
            ->where('so.id', $id)
            ->get()
            ->getRowArray();

        if (!$opname) {
            throw new RuntimeException('Stock Opname tidak ditemukan.');
        }

        $items = $this->db->table('stock_opname_items soi')
            ->select('
            soi.*,
            p.sku,
            p.name AS product_name,
            pb.id AS lot_id,
            pb.lot_code,
            pb.batch_number,
            pb.expired_at
        ')
            ->join('products p', 'p.id = soi.product_id')
            ->join(
                'product_batches pb',
                'pb.id = soi.batch_id'
                . ' AND pb.organization_id = ' . $tenant['organization_id']
                . ' AND ' . $this->scope->batchScopeSql('pb', $tenant['organization_unit_id']),
                'left',
                false
            )
            ->where('soi.stock_opname_id', $id)
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();

        return [
            'opname' => $opname,
            'items' => $items,
        ];
    }

    public function createStockOpname(
        array $data,
        int $userId
    ): int {
        $number = trim((string) ($data['opname_number'] ?? ''));
        $date = trim((string) ($data['opname_date'] ?? ''));
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($userId <= 0) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        if ($number === '') {
            throw new InvalidArgumentException(
                'Nomor stock opname wajib diisi.'
            );
        }

        if (strlen($number) > 40) {
            throw new InvalidArgumentException(
                'Nomor stock opname maksimal 40 karakter.'
            );
        }

        if (!$this->isValidDate($date)) {
            throw new InvalidArgumentException(
                'Tanggal stock opname tidak valid.'
            );
        }

        $tenant = $this->tenant->current();
        $requestedLocationId = isset($data['location_id']) && $data['location_id'] !== ''
            ? $this->positiveInteger($data['location_id'], 'Lokasi opname')
            : null;
        $locationId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $requestedLocationId
        );
        $hasChildLocations = $this->db->table('inventory_locations')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('parent_location_id', $locationId)
            ->countAllResults();
        if ($hasChildLocations > 0) {
            throw new InvalidArgumentException('Stock opname harus dilakukan pada lokasi penyimpanan terakhir (rak/bin), bukan lokasi induk yang memiliki sublokasi.');
        }
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }

        try {
            // Cek nomor opname di dalam transaksi.
            $exists = $this->db->table('stock_opnames')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('opname_number', $number)
                ->countAllResults();

            if ($exists > 0) {
                throw new InvalidArgumentException(
                    'Nomor stock opname sudah digunakan.'
                );
            }

            // Snapshot saldo lokasi mencakup produk tanpa lot (batch_id = NULL)
            // maupun produk yang memakai lot. Lock dilakukan pada baris saldo.
            $batches = $this->db->query(
                "SELECT ib.product_id, ib.batch_id,
                        ib.quantity_on_hand AS quantity_remaining
                 FROM inventory_balances ib
                 WHERE ib.organization_id = ?
                   AND ib.organization_unit_id = ?
                   AND ib.location_id = ?
                   AND ib.quantity_on_hand > 0
                 ORDER BY ib.product_id ASC, ib.batch_id ASC
                 FOR UPDATE",
                [$tenant['organization_id'], $tenant['organization_unit_id'], $locationId]
            )->getResultArray();

            if (empty($batches)) {
                throw new RuntimeException(
                    'Tidak ada saldo persediaan pada lokasi yang dipilih untuk stock opname.'
                );
            }

            $opnameId = $this->stockOpnameModel->insert([
                'opname_number' => $number,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'location_id'   => $locationId,
                'opname_date'   => $date,
                'status'        => 'draft',
                'notes'         => $notes !== '' ? $notes : null,
                'created_by'    => $userId,
                'updated_by'    => $userId,
            ], true);

            if (!$opnameId) {
                throw new RuntimeException(
                    'Gagal membuat stock opname.'
                );
            }

            $items = [];

            foreach ($batches as $batch) {
                $items[] = [
                    'stock_opname_id'    => (int) $opnameId,
                    'organization_id'      => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'product_id'         => (int) $batch['product_id'],
                    'batch_id'             => $batch['batch_id'] !== null ? (int) $batch['batch_id'] : null,
                    'system_quantity'    => round(
                        (float) $batch['quantity_remaining'],
                        3
                    ),
                    'counted_quantity'   => null,
                    'difference_quantity' => null,
                    'notes'              => null,
                ];
            }

            if (!$this->stockOpnameItemModel->insertBatch($items)) {
                throw new RuntimeException(
                    'Gagal membuat item stock opname.'
                );
            }

            $this->commitTransaction();

            return (int) $opnameId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveStockOpnameCounts(
        int $opnameId,
        array $data,
        int $userId
    ): array {
        $items = $data['items'] ?? [];

        if ($opnameId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException(
                'ID stock opname atau user tidak valid.'
            );
        }

        if (!is_array($items) || empty($items)) {
            throw new InvalidArgumentException(
                'Data penghitungan stock opname wajib diisi.'
            );
        }

        $tenant = $this->tenant->current();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }

        try {
            // Lock header untuk mencegah save bersamaan dengan posting.
            $opname = $this->db->query(
                'SELECT *
             FROM stock_opnames
             WHERE id = ?
               AND organization_id = ?
               AND organization_unit_id = ?
             FOR UPDATE',
                [$opnameId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$opname) {
                throw new RuntimeException(
                    'Stock opname tidak ditemukan.'
                );
            }

            if ($opname['status'] !== 'draft') {
                throw new RuntimeException(
                    'Stock opname bukan berstatus draft.'
                );
            }

            // Lock seluruh item opname.
            $existingItems = $this->db->query(
                'SELECT *
             FROM stock_opname_items
             WHERE stock_opname_id = ?
             ORDER BY id ASC
             FOR UPDATE',
                [$opnameId]
            )->getResultArray();

            if (empty($existingItems)) {
                throw new RuntimeException(
                    'Stock opname tidak memiliki item.'
                );
            }

            $existingMap = [];

            foreach ($existingItems as $existingItem) {
                $existingMap[(int) $existingItem['id']] = $existingItem;
            }

            $normalizedItems = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException(
                        'Format item stock opname tidak valid.'
                    );
                }

                $itemId = (int) ($item['item_id'] ?? 0);
                $quantity = $item['counted_quantity'] ?? null;

                if ($itemId <= 0 || !isset($existingMap[$itemId])) {
                    throw new InvalidArgumentException(
                        'Item tidak termasuk dalam stock opname ini.'
                    );
                }

                /* if (
                    $quantity === null ||
                    !is_numeric($quantity) ||
                    !is_finite((float) $quantity) ||
                    (float) $quantity < 0
                ) {
                    throw new InvalidArgumentException(
                        'Jumlah fisik harus berupa angka nol atau lebih.'
                    );
                } */

                if (
                    $quantity === null ||
                    !is_numeric($quantity) ||
                    !is_finite((float) $quantity) ||
                    (float) $quantity < 0
                ) {
                    throw new InvalidArgumentException(
                        'Jumlah fisik harus berupa angka nol atau lebih.'
                    );
                }

                // Batas atas wajar: selisih tidak boleh melebihi 2x system_quantity + 1000.
                // Mencegah typo/fraud yang membuat stok dari udara.
                $systemQuantity = (float) $existingMap[$itemId]['system_quantity'];
                $maxAllowed = max(1000.0, ($systemQuantity * 2) + 1000.0);
                if ((float) $quantity > $maxAllowed) {
                    throw new InvalidArgumentException(
                        "Jumlah fisik item {$itemId} tidak wajar (maksimal {$maxAllowed})."
                    );
                }

                if (isset($normalizedItems[$itemId])) {
                    throw new InvalidArgumentException(
                        'Item stock opname dikirim lebih dari satu kali.'
                    );
                }

                $notes = $item['notes'] ?? null;

                /* if ($notes !== null && !is_scalar($notes)) {
                    throw new InvalidArgumentException(
                        'Catatan item tidak valid.'
                    );
                } */

                // SESUDAH
                if ($notes !== null && !is_string($notes)) {
                    throw new InvalidArgumentException(
                        'Catatan item tidak valid.'
                    );
                }

                $normalizedItems[$itemId] = [
                    'counted_quantity' => round((float) $quantity, 3),
                    'notes' => $notes !== null && trim((string) $notes) !== ''
                        ? trim((string) $notes)
                        : null,
                ];
            }

            foreach ($normalizedItems as $itemId => $count) {
                $existing = $existingMap[$itemId];

                $difference = round(
                    $count['counted_quantity']
                        - (float) $existing['system_quantity'],
                    3
                );

                if (!$this->stockOpnameItemModel->update(
                    $itemId,
                    [
                        'counted_quantity'    => $count['counted_quantity'],
                        'difference_quantity' => $difference,
                        'notes'               => $count['notes'],
                    ]
                )) {
                    throw new RuntimeException(
                        "Gagal menyimpan penghitungan item {$itemId}."
                    );
                }
            }

            if (!$this->stockOpnameModel->update($opnameId, [
                'updated_by' => $userId,
            ])) {
                throw new RuntimeException(
                    'Gagal memperbarui stock opname.'
                );
            }

            $this->commitTransaction();

            return [
                'opname_id'     => $opnameId,
                'updated_items' => count($normalizedItems),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function postStockOpname(
        int $opnameId,
        int $userId
    ): array {
        if ($opnameId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException(
                'ID stock opname atau user tidak valid.'
            );
        }

        $tenant = $this->tenant->current();
        $adjustmentGain = '0.00';
        $adjustmentLoss = '0.00';
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }

        try {
            // Lock header agar tidak terjadi posting ganda.
            $opname = $this->db->query(
                'SELECT *
             FROM stock_opnames
             WHERE id = ?
               AND organization_id = ?
               AND organization_unit_id = ?
             FOR UPDATE',
                [$opnameId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$opname) {
                throw new RuntimeException(
                    'Stock opname tidak ditemukan.'
                );
            }

            if ($opname['status'] !== 'draft') {
                throw new RuntimeException(
                    'Stock opname sudah diposting atau tidak berstatus draft.'
                );
            }

            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $opname['location_id']
            );
            $hasChildLocations = $this->db->table('inventory_locations')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('parent_location_id', $locationId)
                ->countAllResults();
            if ($hasChildLocations > 0) {
                throw new RuntimeException('Stock opname tidak dapat diposting pada lokasi induk yang sekarang memiliki sublokasi. Buat opname pada rak/bin penyimpanan.');
            }

            // Lock identitas stok dengan urutan produk/batch yang konsisten lintas proses inventory.
            $items = $this->db->query(
                'SELECT *
             FROM stock_opname_items
             WHERE stock_opname_id = ?
             ORDER BY product_id ASC, batch_id ASC, id ASC
             FOR UPDATE',
                [$opnameId]
            )->getResultArray();

            if (empty($items)) {
                throw new RuntimeException(
                    'Stock opname tidak memiliki item.'
                );
            }

            $batchIds = [];

            foreach ($items as $item) {
                if ($item['counted_quantity'] === null) {
                    throw new RuntimeException(
                        'Masih ada item yang belum dihitung.'
                    );
                }

                if (
                    !is_numeric($item['counted_quantity']) ||
                    !is_finite((float) $item['counted_quantity']) ||
                    (float) $item['counted_quantity'] < 0
                ) {
                    throw new RuntimeException(
                        'Jumlah fisik pada item tidak valid.'
                    );
                }

                $batchId = (int) ($item['batch_id'] ?? 0);
                // 0 adalah identitas saldo produk yang tidak memakai lot.
                if ($batchId > 0) {
                    $batchIds[] = $batchId;
                }
            }

            $batchIds = array_values(array_unique($batchIds));
            sort($batchIds);

            // Hanya identitas lot (> 0) yang perlu dikunci pada product_batches.
            $batches = [];
            if ($batchIds !== []) {
                $placeholders = implode(',', array_fill(0, count($batchIds), '?'));
                $batches = $this->db->query(
                    "SELECT * FROM product_batches
                     WHERE id IN ({$placeholders})
                        AND organization_id = ?
                        AND (organization_unit_id IS NULL OR organization_unit_id = ?)
                     ORDER BY id ASC FOR UPDATE",
                    array_merge($batchIds, [$tenant['organization_id'], $tenant['organization_unit_id']])
                )->getResultArray();
            }

            $batchMap = [];

            foreach ($batches as $batch) {
                $batchMap[(int) $batch['id']] = $batch;
            }

            if (count($batchMap) !== count($batchIds)) {
                throw new RuntimeException(
                    'Satu atau lebih batch stock opname tidak ditemukan.'
                );
            }

            foreach ($items as $item) {
                $itemId = (int) $item['id'];
                $batchId = (int) ($item['batch_id'] ?? 0);
                $batch = $batchId > 0 ? ($batchMap[$batchId] ?? null) : null;

                if ($batchId > 0 && $batch === null) {
                    throw new RuntimeException("Batch ID {$batchId} tidak ditemukan.");
                }

                if ($batch !== null && (int) $batch['product_id'] !== (int) $item['product_id']) {
                    throw new RuntimeException(
                        "Produk pada batch {$batch['batch_number']} tidak sesuai dengan item opname."
                    );
                }

                $systemQuantity = round(
                    (float) $item['system_quantity'],
                    3
                );

                $balance = $this->db->query(
                    'SELECT * FROM inventory_balances
                     WHERE organization_id = ?
                       AND organization_unit_id = ?
                       AND location_id = ?
                       AND product_id = ?
                       AND batch_key = ?
                     FOR UPDATE',
                    [
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        $batchId,
                    ]
                )->getRowArray();

                if ($balance === null) {
                    $identityLabel = $batch !== null ? 'batch ' . $batch['lot_code'] : 'produk #' . (int) $item['product_id'];
                    throw new RuntimeException("Saldo {$identityLabel} tidak ditemukan pada lokasi opname.");
                }

                $currentQuantity = round(
                    (float) $balance['quantity_on_hand'],
                    3
                );

                $countedQuantity = round(
                    (float) $item['counted_quantity'],
                    3
                );

                // Optimistic concurrency check.
                if (abs($currentQuantity - $systemQuantity) > 0.0005) {
                    $identityLabel = $batch !== null ? 'batch ' . $batch['batch_number'] : 'produk #' . (int) $item['product_id'];
                    throw new RuntimeException("Saldo {$identityLabel} telah berubah sejak stock opname dibuat. Posting dibatalkan.");
                }

                $difference = round(
                    $countedQuantity - $systemQuantity,
                    3
                );

                if ((float) $balance['quantity_reserved'] - $countedQuantity > 0.0005) {
                    $identityLabel = $batch !== null ? 'batch ' . $batch['lot_code'] : 'produk #' . (int) $item['product_id'];
                    throw new RuntimeException("Jumlah fisik {$identityLabel} lebih kecil dari stok yang sedang direservasi.");
                }

                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) $item['product_id']
                );
                $batchIdentity = $batchId > 0 ? $batchId : null;
                $unitCost = $policy['costing_method'] === 'weighted_average'
                    ? (float) $balance['unit_cost']
                    : (float) ($batch['unit_cost'] ?? $balance['unit_cost'] ?? 0);
                $movementUnitCost = $unitCost;

                if ($difference > 0) {
                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        $batchIdentity,
                        $difference,
                        $unitCost,
                        $opname['opname_date'] . ' 00:00:00',
                        $batch['expired_at'] ?? null
                    );

                    $adjustmentGain = bcadd(
                        $adjustmentGain,
                        bcmul(
                            number_format($difference, 3, '.', ''),
                            number_format($unitCost, 6, '.', ''),
                            2
                        ),
                        2
                    );
                } elseif ($difference < 0) {
                    $issueStrategy = InventoryIssueStrategyResolver::resolve($policy['issue_strategy']);
                    $consumedLayers = $this->inventoryBalances->consumeInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        $batchIdentity,
                        abs($difference),
                        $issueStrategy,
                        $policy['costing_method']
                    );

                    $lossValue = 0.0;
                    foreach ($consumedLayers as $consumedLayer) {
                        $lossValue += (float) $consumedLayer['total_cost'];
                    }
                    $movementUnitCost = abs($difference) > 0
                        ? $lossValue / abs($difference)
                        : $unitCost;

                    $adjustmentLoss = bcadd(
                        $adjustmentLoss,
                        number_format($lossValue, 2, '.', ''),
                        2
                    );
                }

                // product_batches.quantity_remaining hanya agregat untuk item lot.
                if ($batch !== null) {
                    $aggregateQuantity = round((float) $batch['quantity_remaining'] + $difference, 3);
                    if ($aggregateQuantity < -0.0005 || !$this->productBatchModel->update(
                        $batchId,
                        ['quantity_remaining' => max(0, $aggregateQuantity)]
                    )) {
                        throw new RuntimeException("Gagal memperbarui agregat batch {$batch['lot_code']}.");
                    }
                }

                // Simpan selisih untuk semua item, termasuk selisih nol.
                if (!$this->stockOpnameItemModel->update(
                    $itemId,
                    [
                        'difference_quantity' => $difference,
                    ]
                )) {
                    throw new RuntimeException(
                        "Gagal memperbarui selisih item {$itemId}."
                    );
                }

                // Tidak membuat mutasi apabila tidak ada selisih.
                if ($difference == 0.0) {
                    continue;
                }

                $movementType = $difference > 0 ? 'in' : 'out';

                $quantityIn = $difference > 0
                    ? $difference
                    : 0;

                $quantityOut = $difference < 0
                    ? abs($difference)
                    : 0;

                $movementId = $this->stockMovementModel->insert([
                    'product_id'     => (int) $item['product_id'],
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'location_id'    => $locationId,
                    'batch_id'       => $batchId > 0 ? $batchId : null,
                    'movement_date'  => $opname['opname_date'] . ' 00:00:00',
                    'movement_type'  => $movementType,
                    'reference_type' => 'stock_opname',
                    'reference_id'   => $opnameId,
                    'quantity_in'    => $quantityIn,
                    'quantity_out'   => $quantityOut,
                    'unit_cost'      => $movementUnitCost,
                    'notes'          => 'Penyesuaian Stock Opname ' .
                        $opname['opname_number'],
                    'created_by'     => $userId,
                ]);

                if (!$movementId) {
                    $identityLabel = $batch !== null
                        ? 'batch ' . $batch['batch_number']
                        : 'produk #' . (int) $item['product_id'];
                    throw new RuntimeException("Gagal mencatat mutasi {$identityLabel}.");
                }
            }

            // Catat selisih nilai persediaan dalam ledger pada transaksi yang sama.
            (new AccountingService($this->db))->postStockAdjustment(
                $opnameId,
                (string) $opname['opname_number'],
                (string) $opname['opname_date'],
                $adjustmentGain,
                $adjustmentLoss,
                $userId,
                $tenant
            );

            if (!$this->stockOpnameModel->update(
                $opnameId,
                [
                    'status'     => 'posted',
                    'updated_by' => $userId,
                ]
            )) {
                throw new RuntimeException(
                    'Gagal menyelesaikan posting stock opname.'
                );
            }

            $this->commitTransaction();

            $creatorId = (int) ($opname['created_by'] ?? 0);
            if ($creatorId > 0) {
                try {
                    (new NotificationService())->createForUser([
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'recipient_user_id' => $creatorId,
                        'created_by' => $userId,
                        'category' => 'inventory',
                        'severity' => 'success',
                        'title' => 'Stock opname diposting',
                        'message' => 'Stock Opname ' . (string) $opname['opname_number'] . ' telah diposting dan selisih stok telah diproses.',
                        'source_module' => 'Inventory',
                        'entity_type' => 'stock_opname',
                        'entity_id' => $opnameId,
                        'dedupe_key' => 'stock-opname-posted:' . $opnameId,
                    ]);
                } catch (Throwable $notificationError) {
                    log_message('error', '[StockOpnameService] Notification failed: ' . $notificationError->getMessage());
                }
            }

            return [
                'opname_id'     => $opnameId,
                'opname_number' => $opname['opname_number'],
                'status'        => 'posted',
                'total_items'   => count($items),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function commitTransaction(): void
    {
        if ($this->db->transStatus() === false) {
            throw new RuntimeException(
                'Transaksi database gagal.'
            );
        }

        if (!$this->db->transCommit()) {
            throw new RuntimeException(
                'Gagal melakukan commit transaksi database.'
            );
        }
    }
}
