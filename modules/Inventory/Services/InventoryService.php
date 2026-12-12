<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use Config\Database;
use Modules\Inventory\Models\ProductBatchModel;
use Modules\Inventory\Models\StockMovementModel;
use Modules\Procurement\Models\GoodsReceiptItemModel;
use Modules\Inventory\Models\StockOpnameModel;
use Modules\Inventory\Models\StockOpnameItemModel;
use Modules\Procurement\Models\GoodsReceiptModel;
use Modules\Procurement\Models\PurchaseOrderModel;
use InvalidArgumentException;
use DateTimeImmutable;
use RuntimeException;
use Throwable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;

class InventoryService
{
    protected $db;

    protected GoodsReceiptModel $goodsReceiptModel;
    protected GoodsReceiptItemModel $goodsReceiptItemModel;
    protected ProductBatchModel $productBatchModel;
    protected StockMovementModel $stockMovementModel;
    protected PurchaseOrderModel $purchaseOrderModel;
    protected StockOpnameModel $stockOpnameModel;
    protected StockOpnameItemModel $stockOpnameItemModel;
    private DatabaseConnect $dbGroup;
    private ?array $tenantContext = null;
    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;

    public function __construct()
    {
        $this->dbGroup = config(DatabaseConnect::class);

        $this->db = Database::connect($this->dbGroup->con);

        $this->goodsReceiptModel = new GoodsReceiptModel();
        $this->goodsReceiptItemModel = new GoodsReceiptItemModel();
        $this->productBatchModel = new ProductBatchModel();
        $this->stockMovementModel = new StockMovementModel();
        $this->purchaseOrderModel = new PurchaseOrderModel();
        $this->stockOpnameModel = new StockOpnameModel();
        $this->stockOpnameItemModel = new StockOpnameItemModel();
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->inventoryPolicies = new InventoryPolicyService($this->db);
    }

    /**
     * Resolve the authenticated user's active organization and unit.
     * Operational inventory queries fail closed when no unit context exists.
     */
    private function currentTenant(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);

        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak terautentikasi.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException(
                'Konteks organisasi dan unit aktif wajib dipilih.'
            );
        }

        return $this->tenantContext = [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    public function getStockOverview(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $tenant = $this->currentTenant();

        $locationId = isset($filters['location_id']) && $filters['location_id'] !== ''
            ? $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            )
            : null;

        $countBuilder = $this->db->table('products p')
            ->join(
                'inventory_balances ib',
                'ib.product_id = p.id'
                    . ' AND ib.organization_id = ' . $tenant['organization_id']
                    . ' AND ib.organization_unit_id = ' . $tenant['organization_unit_id'],
                'left',
                false
            );

        $countBuilder->groupStart()
            ->where('p.organization_id', $tenant['organization_id'])
            ->orWhere('p.organization_id IS NULL', null, false)
            ->groupEnd();

        if ($locationId !== null) {
            $countBuilder->where('ib.location_id', $locationId);
        }

        if ($search !== '') {
            $countBuilder->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->orLike('p.name', $search)
                ->groupEnd();
        }

        $totalRow = $countBuilder
            ->select('COUNT(DISTINCT p.id) AS total', false)
            ->get()
            ->getRowArray();
        $total = (int) ($totalRow['total'] ?? 0);

        $builder = $this->db->table('products p')
            ->select("
                p.id AS product_id,
                p.sku,
                p.barcode,
                p.name AS product_name,
                COALESCE(pis.tracking_method, 'lot') AS tracking_method,
                COALESCE(pis.stock_managed, 1) AS stock_managed,
                COALESCE(SUM(
                    CASE
                        WHEN ib.batch_id IS NULL
                          OR (pb.status = 'available'
                              AND (pb.expired_at IS NULL OR pb.expired_at >= CURDATE()))
                        THEN ib.quantity_available
                        ELSE 0
                    END
                ), 0) AS available_stock,
                COALESCE(SUM(
                    CASE
                        WHEN ib.quantity_on_hand > 0 AND pb.expired_at < CURDATE()
                        THEN ib.quantity_on_hand
                        ELSE 0
                    END
                ), 0) AS expired_stock,
                COUNT(DISTINCT pb.id) AS batch_count
            ", false)
            ->join(
                'inventory_balances ib',
                'ib.product_id = p.id'
                    . ' AND ib.organization_id = ' . $tenant['organization_id']
                    . ' AND ib.organization_unit_id = ' . $tenant['organization_unit_id'],
                'left',
                false
            )
            ->join(
                'product_inventory_settings pis',
                'pis.product_id = p.id',
                'left'
            )
            ->join(
                'product_batches pb',
                'pb.id = ib.batch_id'
                    . ' AND pb.organization_id = ib.organization_id'
                    . ' AND pb.organization_unit_id = ib.organization_unit_id',
                'left',
                false
            );

        $builder->groupStart()
            ->where('p.organization_id', $tenant['organization_id'])
            ->orWhere('p.organization_id IS NULL', null, false)
            ->groupEnd();

        if ($locationId !== null) {
            $builder->where('ib.location_id', $locationId);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->orLike('p.name', $search)
                ->groupEnd();
        }

        $items = $builder
            ->groupBy('p.id')
            ->orderBy('p.name', 'ASC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        foreach ($items as &$item) {
            $policy = $this->inventoryPolicies->resolve(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $item['product_id']
            );
            $item['tracking_method'] = $policy['tracking_method'];
            $item['stock_managed'] = $policy['stock_managed'];
        }
        unset($item);

        return [
            'items' => $items,
            'pagination' => $this->paginationData(
                $page,
                $perPage,
                $total
            ),
        ];
    }

    public function getBatches(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $tenant = $this->currentTenant();

        $builder = $this->db->table('product_batches pb')
            ->where('pb.organization_id', $tenant['organization_id'])
            ->where('pb.organization_unit_id', $tenant['organization_unit_id'])
            ->join('products p', 'p.id = pb.product_id')
            ->select('
                pb.*,
                p.sku,
                p.barcode,
                p.name AS product_name
            ');

        if (isset($filters['location_id']) && $filters['location_id'] !== '') {
            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $builder->join(
                'inventory_balances ib',
                'ib.batch_id = pb.id'
                    . ' AND ib.organization_id = pb.organization_id'
                    . ' AND ib.organization_unit_id = pb.organization_unit_id',
                'inner',
                false
            )
                ->where('ib.location_id', $locationId)
                ->select('ib.quantity_on_hand AS location_quantity, ib.quantity_available AS location_available');
        }

        if (!empty($filters['product_id'])) {
            $builder->where('pb.product_id', (int) $filters['product_id']);
        }

        if (!empty($filters['status'])) {
            $builder->where('pb.status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);

            $builder->groupStart()
                ->like('pb.lot_code', $search)
                ->orLike('pb.batch_number', $search)
                ->orLike('p.sku', $search)
                ->orLike('p.name', $search)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $items = $builder
            ->orderBy('pb.expired_at', 'ASC')
            ->orderBy('pb.id', 'DESC')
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

    public function getBatchDetail(int $batchId): array
    {
        $tenant = $this->currentTenant();

        $batch = $this->db->table('product_batches pb')
            ->where('pb.organization_id', $tenant['organization_id'])
            ->where('pb.organization_unit_id', $tenant['organization_unit_id'])
            ->select('
            pb.*,
            p.sku,
            p.barcode,
            p.name AS product_name
        ')
            ->join('products p', 'p.id = pb.product_id')
            ->where('pb.id', $batchId)
            ->get()
            ->getRowArray();

        if (!$batch) {
            throw new RuntimeException('Product batch tidak ditemukan.');
        }

        $batch['location_balances'] = $this->db->table('inventory_balances ib')
            ->select('ib.location_id, l.location_code, l.location_name, ib.quantity_on_hand, ib.quantity_reserved, ib.quantity_available, ib.unit_cost')
            ->join('inventory_locations l', 'l.id = ib.location_id')
            ->where('ib.organization_id', $tenant['organization_id'])
            ->where('ib.organization_unit_id', $tenant['organization_unit_id'])
            ->where('ib.batch_id', $batchId)
            ->orderBy('l.location_name', 'ASC')
            ->get()->getResultArray();

        return $batch;
    }

    public function getMovements(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        foreach (['date_from', 'date_to'] as $field) {
            if (!empty($filters[$field]) && !$this->isValidDate((string) $filters[$field])) {
                throw new InvalidArgumentException("Format {$field} harus YYYY-MM-DD.");
            }
        }

        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
            throw new InvalidArgumentException(
                'Tanggal mulai tidak boleh melebihi tanggal akhir.'
            );
        }

        $tenant = $this->currentTenant();

        $builder = $this->db->table('stock_movements sm')
            ->where('sm.organization_id', $tenant['organization_id'])
            ->where('sm.organization_unit_id', $tenant['organization_unit_id'])
            ->select('
            sm.*,
            p.sku,
            p.name AS product_name,
            l.location_code,
            l.location_name,
            pb.id AS lot_id,
            pb.lot_code,
            pb.batch_number,
            pb.source_type AS lot_source_type,
            pb.source_id AS lot_source_id,
            pb.source_line_id AS lot_source_line_id
        ')
            ->join('products p', 'p.id = sm.product_id')
            ->join(
                'inventory_locations l',
                'l.id = sm.location_id'
                    . ' AND l.organization_id = sm.organization_id'
                    . ' AND l.organization_unit_id = sm.organization_unit_id',
                'left',
                false
            )
            ->join(
                'product_batches pb',
                'pb.id = sm.batch_id'
                    . ' AND pb.organization_id = ' . $tenant['organization_id']
                    . ' AND pb.organization_unit_id = ' . $tenant['organization_unit_id'],
                'left',
                false
            );

        if (!empty($filters['location_id'])) {
            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $builder->where('sm.location_id', $locationId);
        }

        if (!empty($filters['product_id'])) {
            $builder->where('sm.product_id', (int) $filters['product_id']);
        }

        if (!empty($filters['movement_type'])) {
            $builder->where('sm.movement_type', $filters['movement_type']);
        }

        if (!empty($filters['reference_type'])) {
            $builder->where('sm.reference_type', $filters['reference_type']);
        }

        if (!empty($filters['reference_id'])) {
            $builder->where('sm.reference_id', (int) $filters['reference_id']);
        }

        if ($dateFrom) {
            $builder->where('sm.movement_date >=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $nextDate = (new DateTimeImmutable($dateTo))
                ->modify('+1 day')
                ->format('Y-m-d');
            $builder->where('sm.movement_date <', $nextDate . ' 00:00:00');
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);

            $builder->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.name', $search)
                ->orLike('pb.lot_code', $search)
                ->orLike('pb.batch_number', $search)
                ->orLike('sm.notes', $search)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $items = $builder
            ->orderBy('sm.movement_date', 'DESC')
            ->orderBy('sm.id', 'DESC')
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

    public function getOpnames(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $tenant = $this->currentTenant();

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
        $tenant = $this->currentTenant();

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
                    . ' AND pb.organization_unit_id = ' . $tenant['organization_unit_id'],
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
    public function getInventoryLocations(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $builder = $this->db->table('inventory_locations')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id']);

        if (array_key_exists('is_active', $filters)) {
            $builder->where('is_active', (int) (bool) $filters['is_active']);
        }

        return $builder->orderBy('is_default', 'DESC')
            ->orderBy('location_name', 'ASC')
            ->get()->getResultArray();
    }

    public function createInventoryLocation(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        $code = strtoupper(trim((string) ($data['location_code'] ?? '')));
        $name = trim((string) ($data['location_name'] ?? ''));
        $type = strtolower(trim((string) ($data['location_type'] ?? 'warehouse')));
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $isDefault = (bool) ($data['is_default'] ?? false);
        $rawNotes = $data['notes'] ?? null;
        if ($rawNotes !== null && !is_string($rawNotes)) {
            throw new InvalidArgumentException('Catatan lokasi harus berupa teks.');
        }
        $notes = trim((string) ($rawNotes ?? ''));

        if ($code === '' || strlen($code) > 40 || !preg_match('/^[A-Z0-9][A-Z0-9._-]*$/', $code)) {
            throw new InvalidArgumentException('Kode lokasi wajib diisi dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.');
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Nama lokasi wajib diisi maksimal 120 karakter.');
        }
        if (!in_array($type, ['warehouse', 'store', 'rack', 'transit', 'other'], true)) {
            throw new InvalidArgumentException('Jenis lokasi inventory tidak valid.');
        }
        if ($isDefault && !$isActive) {
            throw new InvalidArgumentException('Lokasi default harus dalam keadaan aktif.');
        }

        $tenant = $this->currentTenant();
        $this->db->transBegin();

        try {
            $existingDefault = $this->db->table('inventory_locations')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('is_default', 1)
                ->where('is_active', 1)
                ->countAllResults();
            if ($existingDefault === 0) {
                if (!$isActive) {
                    throw new InvalidArgumentException(
                        'Lokasi pertama pada unit harus aktif agar dapat menjadi lokasi default.'
                    );
                }
                $isDefault = true;
            }

            if ($isDefault) {
                $this->db->table('inventory_locations')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('is_default', 1)
                    ->update(['is_default' => 0]);
            }

            $inserted = $this->db->table('inventory_locations')->insert([
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'location_code' => $code,
                'location_name' => $name,
                'location_type' => $type,
                'is_default' => $isDefault ? 1 : 0,
                'is_active' => $isActive ? 1 : 0,
                'notes' => $notes !== '' ? $notes : null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if (!$inserted) {
                throw new RuntimeException('Gagal membuat lokasi inventory.');
            }

            $id = (int) $this->db->insertID();
            if ($id < 1) {
                throw new RuntimeException('ID lokasi inventory tidak berhasil dibuat.');
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan lokasi inventory.');
            }

            return $id;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function getInventoryTransfers(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $builder = $this->db->table('inventory_transfers t')
            ->select('t.*, src.location_code AS from_location_code, src.location_name AS from_location_name, dst.location_code AS to_location_code, dst.location_name AS to_location_name')
            ->join('inventory_locations src', 'src.id = t.from_location_id')
            ->join('inventory_locations dst', 'dst.id = t.to_location_id')
            ->where('t.organization_id', $tenant['organization_id'])
            ->where('t.organization_unit_id', $tenant['organization_unit_id']);

        if (!empty($filters['status'])) {
            $builder->where('t.status', (string) $filters['status']);
        }
        if (!empty($filters['search'])) {
            $builder->like('t.transfer_number', trim((string) $filters['search']));
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();
        $items = $builder->orderBy('t.transfer_date', 'DESC')
            ->orderBy('t.id', 'DESC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        return [
            'items' => $items,
            'pagination' => $this->paginationData($page, $perPage, $total),
        ];
    }

    public function createInventoryTransfer(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        $tenant = $this->currentTenant();
        $fromId = $this->positiveInteger($data['from_location_id'] ?? null, 'Lokasi asal');
        $toId = $this->positiveInteger($data['to_location_id'] ?? null, 'Lokasi tujuan');
        if ($fromId === $toId) {
            throw new InvalidArgumentException('Lokasi asal dan tujuan harus berbeda.');
        }

        $rawTransferNotes = $data['notes'] ?? null;
        if ($rawTransferNotes !== null && !is_string($rawTransferNotes)) {
            throw new InvalidArgumentException('Catatan transfer harus berupa teks.');
        }

        $items = $data['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 500) {
            throw new InvalidArgumentException('Transfer harus memiliki 1 sampai 500 item.');
        }

        $fromId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $fromId
        );
        $toId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $toId
        );

        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Format item transfer tidak valid.');
            }
            $batchId = $this->nonNegativeInteger($item['batch_id'] ?? null, 'Batch');
            $productId = $batchId > 0
                ? null
                : $this->positiveInteger($item['product_id'] ?? null, 'Produk');
            $quantity = $item['quantity'] ?? null;
            if (!is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity <= 0) {
                throw new InvalidArgumentException('Kuantitas transfer harus lebih besar dari nol.');
            }
            $lineKey = ($productId ?? 0) . ':' . $batchId;
            if (isset($normalized[$lineKey])) {
                throw new InvalidArgumentException('Produk/batch yang sama tidak boleh dikirim lebih dari sekali dalam satu transfer.');
            }
            $itemNotes = $item['notes'] ?? null;
            if ($itemNotes !== null && !is_string($itemNotes)) {
                throw new InvalidArgumentException('Catatan item transfer harus berupa teks.');
            }
            $normalized[$lineKey] = [
                'batch_id' => $batchId,
                'product_id' => $productId,
                'quantity' => round((float) $quantity, 3),
                'notes' => $itemNotes !== null ? trim($itemNotes) : null,
            ];
        }

        $this->db->transBegin();
        try {
            $number = 'TRF-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $inserted = $this->db->table('inventory_transfers')->insert([
                'transfer_number' => $number,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'from_location_id' => $fromId,
                'to_location_id' => $toId,
                'to_organization_unit_id' => $tenant['organization_unit_id'],
                'transfer_date' => date('Y-m-d H:i:s'),
                'status' => 'draft',
                'notes' => $rawTransferNotes !== null ? trim($rawTransferNotes) : null,
                'created_by' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$inserted) {
                throw new RuntimeException('Gagal membuat dokumen transfer inventory.');
            }
            $transferId = (int) $this->db->insertID();

            foreach ($normalized as $line) {
                $batchId = (int) $line['batch_id'];
                $batch = null;

                if ($batchId > 0) {
                    $batch = $this->db->query(
                        'SELECT id, product_id, unit_cost, serial_number, quantity_remaining, status
                         FROM product_batches
                         WHERE id = ?
                           AND organization_id = ? AND organization_unit_id = ?',
                        [$batchId, $tenant['organization_id'], $tenant['organization_unit_id']]
                    )->getRowArray();

                    if ($batch === null || $batch['status'] !== 'available') {
                        throw new RuntimeException('Lot/serial transfer tidak ditemukan atau tidak tersedia pada organisasi/unit aktif.');
                    }
                    $productId = (int) $batch['product_id'];
                } else {
                    $productId = (int) ($line['product_id'] ?? 0);
                }

                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );

                if (!$policy['stock_managed']) {
                    throw new RuntimeException('Produk non-persediaan tidak dapat ditransfer.');
                }

                if ($policy['tracking_method'] === 'none') {
                    if ($batchId > 0) {
                        throw new RuntimeException('Produk tanpa tracking tidak boleh memakai referensi lot/serial.');
                    }
                    $balance = $this->db->table('inventory_balances')
                        ->where('organization_id', $tenant['organization_id'])
                        ->where('organization_unit_id', $tenant['organization_unit_id'])
                        ->where('location_id', $fromId)
                        ->where('product_id', $productId)
                        ->where('batch_id', null)
                        ->get()->getRowArray();
                    $unitCost = (float) ($balance['unit_cost'] ?? 0);
                } elseif ($policy['tracking_method'] === 'lot') {
                    if ($batchId < 1 || !empty($batch['serial_number'])) {
                        throw new RuntimeException('Produk tracking lot harus memakai lot yang valid, bukan serial.');
                    }
                    $unitCost = (float) $batch['unit_cost'];
                } else {
                    if (
                        $batchId < 1
                        || empty($batch['serial_number'])
                        || abs((float) $line['quantity'] - 1.0) > 0.0001
                        || (float) $batch['quantity_remaining'] < 1
                    ) {
                        throw new RuntimeException('Setiap transfer produk serial harus memilih satu serial tersedia dengan kuantitas tepat 1.');
                    }
                    $unitCost = (float) $batch['unit_cost'];
                }

                $lineInserted = $this->db->table('inventory_transfer_items')->insert([
                    'transfer_id' => $transferId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'product_id' => $productId,
                    'batch_id' => $batchId > 0 ? $batchId : null,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $unitCost,
                    'notes' => $line['notes'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$lineInserted) {
                    throw new RuntimeException('Gagal menyimpan detail transfer inventory.');
                }
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan dokumen transfer inventory.');
            }
            return $transferId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function postInventoryTransfer(int $transferId, int $userId): array
    {
        if ($transferId < 1 || $userId < 1) {
            throw new InvalidArgumentException('ID transfer atau user tidak valid.');
        }

        $tenant = $this->currentTenant();
        $this->db->transBegin();

        try {
            $transfer = $this->db->query(
                'SELECT * FROM inventory_transfers
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$transferId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if ($transfer === null) {
                throw new RuntimeException('Dokumen transfer inventory tidak ditemukan.');
            }
            if ($transfer['status'] !== 'draft') {
                throw new RuntimeException('Hanya transfer berstatus draft yang dapat diposting.');
            }

            $fromId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $transfer['from_location_id']
            );
            $toId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $transfer['to_location_id']
            );

            $items = $this->db->query(
                'SELECT * FROM inventory_transfer_items
                 WHERE transfer_id = ? ORDER BY batch_id ASC, id ASC FOR UPDATE',
                [$transferId]
            )->getResultArray();
            if ($items === []) {
                throw new RuntimeException('Transfer tidak memiliki item.');
            }

            foreach ($items as $item) {
                $batchId = (int) $item['batch_id'];
                $productId = (int) $item['product_id'];
                $quantity = round((float) $item['quantity'], 3);
                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );

                if (!$policy['stock_managed']) {
                    throw new RuntimeException('Produk non-persediaan tidak dapat ditransfer.');
                }

                if ($batchId > 0) {
                    $batch = $this->db->query(
                        'SELECT id, serial_number, quantity_remaining, status
                         FROM product_batches
                         WHERE id = ? AND product_id = ?
                           AND organization_id = ? AND organization_unit_id = ?
                         FOR UPDATE',
                        [$batchId, $productId, $tenant['organization_id'], $tenant['organization_unit_id']]
                    )->getRowArray();

                    if ($batch === null || $batch['status'] !== 'available') {
                        throw new RuntimeException('Lot/serial transfer tidak lagi valid pada organisasi/unit aktif.');
                    }

                    if ($policy['tracking_method'] === 'lot' && !empty($batch['serial_number'])) {
                        throw new RuntimeException('Identitas serial tidak dapat diproses sebagai lot biasa.');
                    }

                    if (
                        $policy['tracking_method'] === 'serial'
                        && (
                            empty($batch['serial_number'])
                            || abs($quantity - 1.0) > 0.0001
                            || (float) $batch['quantity_remaining'] < 1
                        )
                    ) {
                        throw new RuntimeException('Transfer serial harus memindahkan satu serial dengan kuantitas tepat 1.');
                    }

                    if ($policy['tracking_method'] === 'none') {
                        throw new RuntimeException('Produk tanpa tracking tidak boleh memakai referensi lot/serial.');
                    }
                } elseif ($policy['tracking_method'] !== 'none') {
                    throw new RuntimeException('Produk lot/serial harus memiliki referensi lot atau serial.');
                }
                $source = $this->db->query(
                    'SELECT * FROM inventory_balances
                     WHERE organization_id = ?
                       AND organization_unit_id = ?
                       AND location_id = ?
                       AND product_id = ?
                       AND batch_id <=> ?
                     FOR UPDATE',
                    [
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $fromId,
                        $productId,
                        $batchId > 0 ? $batchId : null,
                    ]
                )->getRowArray();

                if ($source === null || (float) $source['quantity_available'] + 0.000001 < $quantity) {
                    throw new RuntimeException('Stok pada lokasi asal tidak mencukupi untuk transfer batch ' . $batchId . '.');
                }

                /*  $this->inventoryBalances->decreaseBatchBalance(
                     $tenant['organization_id'],
                     $tenant['organization_unit_id'],
                     $fromId,
                     $productId,
                     $batchId,
                     $quantity
                 );
                 $this->inventoryBalances->increaseBatchBalance(
                     $tenant['organization_id'],
                     $tenant['organization_unit_id'],
                     $toId,
                     $productId,
                     $batchId,
                     $quantity,
                     (float) $item['unit_cost']
                 ); */

                // Pindahkan layer biaya yang benar-benar terpakai agar FIFO/FEFO dan
                // nilai persediaan tetap sama setelah perpindahan lokasi.
                $consumedLayers = $this->inventoryBalances->consumeInventory(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $fromId,
                    $productId,
                    $batchId,
                    $quantity,
                    InventoryBalanceService::METHOD_FIFO
                );

                $totalTransferCost = 0.0;
                if ($policy['costing_method'] === 'weighted_average') {
                    $transferUnitCost = (float) $source['unit_cost'];
                    $totalTransferCost = $quantity * $transferUnitCost;

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $toId,
                        $productId,
                        $batchId,
                        $quantity,
                        $transferUnitCost,
                        date('Y-m-d H:i:s'),
                        null
                    );
                } else {
                    foreach ($consumedLayers as $layer) {
                        $layerQuantity = (float) $layer['quantity'];
                        $layerCost = (float) $layer['unit_cost'];
                        $totalTransferCost += (float) $layer['total_cost'];

                        $this->inventoryBalances->receiveInventory(
                            $tenant['organization_id'],
                            $tenant['organization_unit_id'],
                            $toId,
                            $productId,
                            $batchId,
                            $layerQuantity,
                            $layerCost,
                            (string) $layer['received_at'],
                            $layer['expired_at'] !== null ? (string) $layer['expired_at'] : null
                        );
                    }
                    $transferUnitCost = $quantity > 0
                        ? round($totalTransferCost / $quantity, 6)
                        : (float) $item['unit_cost'];
                }

                foreach ([
                    ['location_id' => $fromId, 'movement_type' => 'out', 'quantity_in' => 0, 'quantity_out' => $quantity],
                    ['location_id' => $toId, 'movement_type' => 'in', 'quantity_in' => $quantity, 'quantity_out' => 0],
                ] as $movement) {
                    $ok = $this->stockMovementModel->insert([
                        'product_id' => $productId,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id' => $movement['location_id'],
                        'batch_id' => $batchId > 0 ? $batchId : null,
                        'movement_date' => date('Y-m-d H:i:s'),
                        'movement_type' => $movement['movement_type'],
                        'reference_type' => 'inventory_transfer',
                        'reference_id' => $transferId,
                        'quantity_in' => $movement['quantity_in'],
                        'quantity_out' => $movement['quantity_out'],
                        'unit_cost' => $transferUnitCost,
                        'notes' => 'Transfer ' . $transfer['transfer_number'],
                        'created_by' => $userId,
                    ]);
                    if (!$ok) {
                        throw new RuntimeException('Gagal mencatat mutasi transfer inventory.');
                    }
                }
            }

            $this->db->table('inventory_transfers')
                ->where('id', $transferId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'draft')
                ->update([
                    'status' => 'posted',
                    'posted_by' => $userId,
                    'posted_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Status transfer gagal diperbarui.');
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal memposting transfer inventory.');
            }

            return [
                'transfer_id' => $transferId,
                'transfer_number' => $transfer['transfer_number'],
                'status' => 'posted',
                'total_items' => count($items),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function nonNegativeInteger(mixed $value, string $label): int
    {
        if (
            is_bool($value)
            || (!is_int($value) && !is_string($value))
            || !preg_match('/^(0|[1-9][0-9]*)$/', (string) $value)
        ) {
            throw new InvalidArgumentException($label . ' harus berupa bilangan bulat nol atau positif.');
        }

        return (int) $value;
    }

    private function positiveInteger(mixed $value, string $label): int
    {
        if (
            is_bool($value)
            || (!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9][0-9]*$/', (string) $value)
        ) {
            throw new InvalidArgumentException($label . ' harus berupa bilangan bulat positif.');
        }

        $number = (int) $value;
        if ($number < 1) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }

        return $number;
    }

    private function paginationData(
        int $page,
        int $perPage,
        int $total
    ): array {
        $totalPages = (int) ceil($total / $perPage);

        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_next' => $page < $totalPages,
            'has_prev' => $page > 1,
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

        $tenant = $this->currentTenant();
        $requestedLocationId = isset($data['location_id']) && $data['location_id'] !== ''
            ? $this->positiveInteger($data['location_id'], 'Lokasi opname')
            : null;
        $locationId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $requestedLocationId
        );
        $this->db->transBegin();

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

            // Snapshot saldo lokasi mencakup produk tanpa lot (batch_id = 0)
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
                    'product_id'         => (int) $batch['product_id'],
                    'batch_id'           => $batch['batch_id'] !== null ? (int) $batch['batch_id'] : null,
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

        $tenant = $this->currentTenant();
        $this->db->transBegin();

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

                if (isset($normalizedItems[$itemId])) {
                    throw new InvalidArgumentException(
                        'Item stock opname dikirim lebih dari satu kali.'
                    );
                }

                $notes = $item['notes'] ?? null;

                if ($notes !== null && !is_scalar($notes)) {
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

        $tenant = $this->currentTenant();
        $this->db->transBegin();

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

            // Lock item dengan urutan batch_id agar konsisten.
            $items = $this->db->query(
                'SELECT *
             FROM stock_opname_items
             WHERE stock_opname_id = ?
             ORDER BY batch_id ASC, id ASC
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
                       AND organization_unit_id = ?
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
                       AND batch_id <=> ?
                     FOR UPDATE',
                    [
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        $batchId > 0 ? $batchId : null,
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

                $unitCost = (float) ($batch['unit_cost'] ?? $balance['unit_cost'] ?? 0);
                $this->inventoryBalances->syncBatchBalance(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $locationId,
                    (int) $item['product_id'],
                    $batchId,
                    $countedQuantity,
                    $unitCost
                );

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
                    'unit_cost'      => $unitCost,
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

    /**
     * Post Goods Receipt and create product batches.
     *
     * $batchBreakdown format:
     *
     * [
     *     receipt_item_id => [
     *         [
     *             'batch_number' => 'BATCH-001',
     *             'expired_at'   => '2027-12-31',
     *             'quantity'     => 60,
     *         ],
     *     ],
     * ]
     */


    public function postGoodsReceipt(
        int $receiptId,
        array $batchBreakdown,
        int $userId,
        array $serialBreakdown = []
    ): array {
        $tenant = $this->currentTenant();
        $this->db->transBegin();

        try {
            // Resolve parent PO without locking the child receipt first.
            // The receipt-to-PO relation is immutable after draft creation.
            $receiptReference = $this->db->table('goods_receipts')
                ->select('id, purchase_order_id, location_id')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()
                ->getRowArray();

            if (!$receiptReference) {
                throw new RuntimeException('Goods Receipt tidak ditemukan.');
            }

            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) ($receiptReference['location_id'] ?? 0)
            );

            $purchaseOrderId = (int) $receiptReference['purchase_order_id'];

            // Global lock order: purchase_orders -> purchase_order_items
            // -> goods_receipts -> goods_receipt_items.
            $purchaseOrder = $this->db->query(
                'SELECT * FROM purchase_orders
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$purchaseOrder) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }

            // Lock PO lines before either receipt header or receipt lines.
            $lockedPoItems = $this->db->query(
                'SELECT id FROM purchase_order_items
                 WHERE purchase_order_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$purchaseOrderId]
            )->getResultArray();

            if ($lockedPoItems === []) {
                throw new RuntimeException('Purchase Order belum memiliki item.');
            }

            // Lock Goods Receipt only after the PO aggregate has been locked.
            $receipt = $this->db->query(
                'SELECT * FROM goods_receipts
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$receipt || (int) $receipt['purchase_order_id'] !== $purchaseOrderId) {
                throw new RuntimeException('Goods Receipt tidak ditemukan atau relasi PO berubah.');
            }

            if ($receipt['status'] !== 'draft') {
                throw new RuntimeException('Goods Receipt harus berstatus draft.');
            }

            // Finally lock receipt lines.
            $items = $this->db->query(
                'SELECT * FROM goods_receipt_items
                 WHERE goods_receipt_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$receiptId]
            )->getResultArray();

            if (empty($items)) {
                throw new RuntimeException(
                    'Goods Receipt belum memiliki item.'
                );
            }

            // 4. Hitung penerimaan receipt ini dalam satuan dasar.
            $currentReceived = [];

            foreach ($items as $item) {
                $poItemId = (int) ($item['purchase_order_item_id'] ?? 0);

                if ($poItemId <= 0) {
                    throw new RuntimeException(
                        'Receipt item harus terhubung dengan item Purchase Order.'
                    );
                }

                $currentReceived[$poItemId] =
                    ($currentReceived[$poItemId] ?? 0)
                    + (float) $item['quantity_base'];
            }

            // 5. Ambil kuantitas PO dan penerimaan posted dalam satuan dasar.
            $poItems = $this->db->query(
                'SELECT
                poi.id,
                poi.quantity_base,
                COALESCE(
                    SUM(
                        CASE
                            WHEN gr.status = "posted"
                             AND gr.id != ?
                            THEN gri.quantity_base
                            ELSE 0
                        END
                    ),
                    0
                ) AS posted_quantity_base
             FROM purchase_order_items poi
              INNER JOIN purchase_orders po
                ON po.id = poi.purchase_order_id
               AND po.organization_id = ?
               AND po.organization_unit_id = ?
             LEFT JOIN goods_receipt_items gri
                ON gri.purchase_order_item_id = poi.id
             LEFT JOIN goods_receipts gr
                ON gr.id = gri.goods_receipt_id
               AND gr.organization_id = ?
               AND gr.organization_unit_id = ?
             WHERE poi.purchase_order_id = ?
             GROUP BY poi.id, poi.quantity_base',
                [
                    $receiptId,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $purchaseOrderId,
                ]
            )->getResultArray();

            if (empty($poItems)) {
                throw new RuntimeException(
                    'Purchase Order belum memiliki item.'
                );
            }

            // 6. Validasi agar penerimaan tidak melebihi jumlah PO.
            foreach ($poItems as $poItem) {
                $poItemId = (int) $poItem['id'];

                $orderedQuantity = (float) $poItem['quantity_base'];
                $postedQuantity = (float) $poItem['posted_quantity_base'];
                $currentQuantity = (float) (
                    $currentReceived[$poItemId] ?? 0
                );

                $totalReceived = $postedQuantity + $currentQuantity;

                if ($totalReceived - $orderedQuantity > 0.0001) {
                    throw new RuntimeException(
                        "Jumlah penerimaan produk pada PO item {$poItemId} melebihi jumlah pesanan."
                    );
                }
            }

            // Pastikan receipt item hanya mengacu ke PO item milik PO ini.
            $validPoItemIds = array_map(
                static fn ($item) => (int) $item['id'],
                $poItems
            );

            foreach (array_keys($currentReceived) as $poItemId) {
                if (!in_array($poItemId, $validPoItemIds, true)) {
                    throw new RuntimeException(
                        "Purchase Order item {$poItemId} tidak ditemukan."
                    );
                }
            }

            // 7. Buat batch dan stock movement dalam satuan dasar.
            $createdBatches = [];

            foreach ($items as $item) {
                $itemId = (int) $item['id'];

                $productId = (int) $item['product_id'];
                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );
                $batchRows = $batchBreakdown[$itemId] ?? [];
                $serialRows = $serialBreakdown[$itemId] ?? [];

                if (!is_array($batchRows)) {
                    throw new RuntimeException(
                        "Format rincian batch untuk receipt item {$itemId} tidak valid."
                    );
                }
                if (!is_array($serialRows)) {
                    throw new RuntimeException(
                        "Format rincian serial untuk receipt item {$itemId} tidak valid."
                    );
                }


                $receivedQuantity = (float) $item['quantity_received'];
                $conversionFactor = (float) $item['conversion_factor'];
                $unitCost = (float) $item['unit_cost'];

                if (
                    !is_finite($receivedQuantity) ||
                    $receivedQuantity <= 0
                ) {
                    throw new RuntimeException(
                        "Jumlah penerimaan receipt item {$itemId} tidak valid."
                    );
                }

                if (
                    !is_finite($conversionFactor) ||
                    $conversionFactor <= 0
                ) {
                    throw new RuntimeException(
                        "Faktor konversi receipt item {$itemId} tidak valid."
                    );
                }

                if (!is_finite($unitCost) || $unitCost < 0) {
                    throw new RuntimeException(
                        "Harga satuan receipt item {$itemId} tidak valid."
                    );
                }

                // Harga pokok per satuan dasar.
                $baseUnitCost = round(
                    $unitCost / $conversionFactor,
                    6
                );

                
                // Policy-driven receipt behavior: non-stock products do not create
                // inventory ledger rows; untracked products use the neutral batch key 0.
                if (!$policy['stock_managed']) {
                    if ($batchRows !== [] || $serialRows !== []) {
                        throw new RuntimeException("Produk non-persediaan tidak boleh menerima rincian lot atau serial pada receipt item {$itemId}.");
                    }
                    continue;
                }

                if ($policy['tracking_method'] === 'none') {
                    if ($batchRows !== [] || $serialRows !== []) {
                        throw new RuntimeException("Produk tanpa tracking tidak boleh menerima rincian lot atau serial pada receipt item {$itemId}.");
                    }

                    $quantityBase = round($receivedQuantity * $conversionFactor, 3);
                    if ($quantityBase <= 0) {
                        throw new RuntimeException("Jumlah penerimaan receipt item {$itemId} tidak valid.");
                    }

                    $movementId = $this->stockMovementModel->insert([
                        'product_id' => $productId,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id' => $locationId,
                        'batch_id' => null,
                        'movement_type' => 'in',
                        'reference_type' => 'goods_receipt',
                        'reference_id' => $receiptId,
                        'quantity_in' => $quantityBase,
                        'quantity_out' => 0,
                        'unit_cost' => $baseUnitCost,
                        'notes' => 'Goods Receipt ' . $receipt['receipt_number'],
                        'created_by' => $userId,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);

                    if (!$movementId) {
                        throw new RuntimeException('Gagal mencatat stock movement untuk produk tanpa tracking.');
                    }

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        $productId,
                        0,
                        $quantityBase,
                        $baseUnitCost,
                        $receipt['received_date'],
                        null
                    );

                    continue;
                }

                if ($policy['tracking_method'] === 'serial') {
                    if ($batchRows !== []) {
                        throw new RuntimeException("Produk serial tidak boleh menerima rincian lot pada receipt item {$itemId}.");
                    }

                    $quantityBase = round($receivedQuantity * $conversionFactor, 3);
                    if ($quantityBase <= 0 || abs($quantityBase - round($quantityBase)) > 0.0001) {
                        throw new RuntimeException("Jumlah satuan dasar produk serial harus berupa bilangan bulat pada receipt item {$itemId}.");
                    }

                    if (count($serialRows) !== (int) round($quantityBase)) {
                        throw new RuntimeException("Jumlah serial harus sama dengan jumlah satuan dasar ({$quantityBase}) pada receipt item {$itemId}.");
                    }

                    $seenSerials = [];
                    foreach ($serialRows as $serialRow) {
                        if (!is_array($serialRow)) {
                            throw new RuntimeException("Format serial pada receipt item {$itemId} tidak valid.");
                        }

                        $serialNumber = trim((string) ($serialRow['serial_number'] ?? ''));
                        if ($serialNumber === '' || mb_strlen($serialNumber) > 120) {
                            throw new RuntimeException("Nomor serial wajib diisi dan maksimal 120 karakter pada receipt item {$itemId}.");
                        }

                        $serialKey = mb_strtolower($serialNumber);
                        if (isset($seenSerials[$serialKey])) {
                            throw new RuntimeException("Nomor serial {$serialNumber} dikirim lebih dari satu kali.");
                        }
                        $seenSerials[$serialKey] = true;

                        $expiredAt = $serialRow['expired_at'] ?? null;
                        if ($expiredAt !== null && $expiredAt !== '' && (!is_string($expiredAt) || !$this->isValidDate($expiredAt))) {
                            throw new RuntimeException("Tanggal kedaluwarsa serial {$serialNumber} tidak valid.");
                        }
                        if ($policy['requires_expiry'] && empty($expiredAt)) {
                            throw new RuntimeException("Tanggal kedaluwarsa wajib diisi untuk serial {$serialNumber}.");
                        }

                        $exists = $this->db->table('product_batches')
                            ->where('organization_id', $tenant['organization_id'])
                            ->where('organization_unit_id', $tenant['organization_unit_id'])
                            ->where('serial_number', $serialNumber)
                            ->countAllResults();
                        if ($exists > 0) {
                            throw new RuntimeException("Nomor serial {$serialNumber} sudah terdaftar pada organisasi/unit ini.");
                        }

                        $serialBatchId = $this->productBatchModel->insert([
                            'lot_code' => $this->generateLotCode(),
                            'product_id' => $productId,
                            'organization_id' => $tenant['organization_id'],
                            'organization_unit_id' => $tenant['organization_unit_id'],
                            'goods_receipt_item_id' => $itemId,
                            'source_type' => 'goods_receipt',
                            'source_id' => $receiptId,
                            'source_line_id' => $itemId,
                            'batch_number' => null,
                            'serial_number' => $serialNumber,
                            'expired_at' => $expiredAt ?: null,
                            'received_quantity' => 1,
                            'quantity_remaining' => 1,
                            'unit_cost' => $baseUnitCost,
                            'status' => 'available',
                        ]);

                        if (!$serialBatchId || (int) $serialBatchId < 1) {
                            throw new RuntimeException("Gagal membuat identitas serial {$serialNumber}.");
                        }

                        $movementId = $this->stockMovementModel->insert([
                            'product_id' => $productId,
                            'organization_id' => $tenant['organization_id'],
                            'organization_unit_id' => $tenant['organization_unit_id'],
                            'location_id' => $locationId,
                            'batch_id' => (int) $serialBatchId,
                            'movement_type' => 'in',
                            'reference_type' => 'goods_receipt',
                            'reference_id' => $receiptId,
                            'quantity_in' => 1,
                            'quantity_out' => 0,
                            'unit_cost' => $baseUnitCost,
                            'notes' => 'Penerimaan serial ' . $serialNumber,
                            'created_by' => $userId,
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);

                        if (!$movementId) {
                            throw new RuntimeException("Gagal mencatat mutasi penerimaan serial {$serialNumber}.");
                        }

                        $this->inventoryBalances->receiveInventory(
                            $tenant['organization_id'],
                            $tenant['organization_unit_id'],
                            $locationId,
                            $productId,
                            (int) $serialBatchId,
                            1,
                            $baseUnitCost,
                            $receipt['received_date'],
                            $expiredAt ?: null
                        );

                        $createdBatches[] = (int) $serialBatchId;
                    }

                    continue;
                }

                if ($serialRows !== []) {
                    throw new RuntimeException("Rincian serial tidak boleh dikirim untuk produk tracking lot pada receipt item {$itemId}.");
                }

                if ($batchRows === []) {
                    throw new RuntimeException("Rincian lot untuk receipt item {$itemId} belum tersedia.");
                }

                if ($policy['requires_expiry']) {
                    foreach ($batchRows as $batchRow) {
                        if (!is_array($batchRow) || empty($batchRow['expired_at'])) {
                            throw new RuntimeException("Tanggal kedaluwarsa wajib diisi untuk receipt item {$itemId}.");
                        }
                    }
                }
$allocatedQuantity = 0.0;

                foreach ($batchRows as $batch) {
                    if (!is_array($batch)) {
                        throw new RuntimeException(
                            'Format rincian batch tidak valid.'
                        );
                    }

                    $batchNumber = trim(
                        (string) ($batch['batch_number'] ?? '')
                    );
                    $batchNumber = $batchNumber !== '' ? $batchNumber : null;

                    // External lot/batch number is optional descriptive data.
                    // The internal lot identity is generated for every stock layer.
                    $quantity = $batch['quantity'] ?? 0;
                    $expiredAt = $batch['expired_at'] ?? null;

                    if (
                        !is_numeric($quantity) ||
                        !is_finite((float) $quantity) ||
                        (float) $quantity <= 0
                    ) {
                        throw new RuntimeException(
                            'Jumlah batch harus lebih besar dari nol.'
                        );
                    }

                    $quantity = (float) $quantity;

                    if (
                        $expiredAt !== null &&
                        (
                            !is_string($expiredAt) ||
                            !$this->isValidDate($expiredAt)
                        )
                    ) {
                        throw new RuntimeException(
                            'Format tanggal kedaluwarsa tidak valid.'
                        );
                    }

                    // Konversi ke satuan dasar produk.
                    $quantityBase = round(
                        $quantity * $conversionFactor,
                        3
                    );

                    if ($quantityBase <= 0) {
                        throw new RuntimeException(
                            'Jumlah batch dalam satuan dasar tidak valid.'
                        );
                    }

                    // Akumulasi menggunakan satuan Goods Receipt.
                    $allocatedQuantity += $quantity;

                    // Buat Product Batch.
                    $batchId = $this->productBatchModel->insert([
                        'lot_code'              => $this->generateLotCode(),
                        'product_id'            => (int) $item['product_id'],
                        'organization_id'       => $tenant['organization_id'],
                        'organization_unit_id'  => $tenant['organization_unit_id'],
                        'goods_receipt_item_id' => $itemId,
                        'source_type'           => 'goods_receipt',
                        'source_id'             => $receiptId,
                        'source_line_id'        => $itemId,
                        'batch_number'          => $batchNumber,
                        'expired_at'            => $expiredAt,
                        'received_quantity'     => $quantityBase,
                        'quantity_remaining'    => $quantityBase,
                        'unit_cost'             => $baseUnitCost,
                        'status'                => 'available',
                    ]);

                    if (!$batchId) {
                        throw new RuntimeException(
                            'Gagal membuat product batch.'
                        );
                    }

                    // Catat Stock Movement dalam satuan dasar.
                    $movementId = $this->stockMovementModel->insert([
                        'product_id'     => (int) $item['product_id'],
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id'    => $locationId,
                        'batch_id'       => (int) $batchId,
                        'movement_date'  => $receipt['received_date'],
                        'movement_type'  => 'in',
                        'reference_type' => 'goods_receipt',
                        'reference_id'   => $receiptId,
                        'quantity_in'    => $quantityBase,
                        'quantity_out'   => 0,
                        'unit_cost'      => $baseUnitCost,
                        'notes'          => 'Goods Receipt ' . $receipt['receipt_number'],
                        'created_by'     => $userId,
                        'created_at'     => date('Y-m-d H:i:s'),
                    ]);

                    if (!$movementId) {
                        throw new RuntimeException(
                            'Gagal mencatat stock movement.'
                        );
                    }

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        (int) $batchId,
                        $quantityBase,
                        $baseUnitCost,
                        $receipt['received_date'],
                        $expiredAt
                    );

                    $createdBatches[] = (int) $batchId;
                }


                // Total alokasi batch harus sama dengan jumlah receipt item.
                if (
                    abs($allocatedQuantity - $receivedQuantity) > 0.0001
                ) {
                    throw new RuntimeException(
                        "Total batch tidak sama dengan jumlah penerimaan pada item {$itemId}."
                    );
                }
            }

            // 8. Update Goods Receipt menjadi posted.
            if (!$this->goodsReceiptModel->update($receiptId, [
                'status'     => 'posted',
                'updated_by' => $userId,
            ])) {
                throw new RuntimeException(
                    'Gagal memperbarui status Goods Receipt.'
                );
            }

            // 9. Tentukan status Purchase Order berdasarkan satuan dasar.
            $allReceived = true;

            foreach ($poItems as $poItem) {
                $poItemId = (int) $poItem['id'];

                $orderedQuantity = (float) $poItem['quantity_base'];
                $postedQuantity = (float) $poItem['posted_quantity_base'];
                $currentQuantity = (float) (
                    $currentReceived[$poItemId] ?? 0
                );

                $totalReceived = $postedQuantity + $currentQuantity;

                if ($totalReceived + 0.0001 < $orderedQuantity) {
                    $allReceived = false;
                    break;
                }
            }

            $purchaseOrderStatus = $allReceived
                ? 'received'
                : 'partial';

            if (!$this->purchaseOrderModel->update($purchaseOrderId, [
                'status'     => $purchaseOrderStatus,
                'updated_by' => $userId,
            ])) {
                throw new RuntimeException(
                    'Gagal memperbarui status Purchase Order.'
                );
            }

            // 10. Commit transaction.
            if ($this->db->transStatus() === false) {
                throw new RuntimeException(
                    'Transaksi inventory gagal.'
                );
            }

            $this->db->transCommit();

            return [
                'receipt_id'            => $receiptId,
                'receipt_number'        => $receipt['receipt_number'],
                'status'                => 'posted',
                'purchase_order_id'     => $purchaseOrderId,
                'purchase_order_status' => $purchaseOrderStatus,
                'batch_ids'             => $createdBatches,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Generate FEFO batch allocation.
     *
     * This method only generates an allocation plan.
     * It does not reduce stock.
     */
    public function getFefoAllocation(
        int $productId,
        float $quantity,
        ?int $locationId = null
    ): array {
        if ($quantity <= 0) {
            throw new RuntimeException(
                'Jumlah permintaan harus lebih besar dari nol.'
            );
        }

        $tenant = $this->currentTenant();
        $policy = $this->inventoryPolicies->resolve(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $productId
        );

        if (!$policy['stock_managed']) {
            return [];
        }

        if ($policy['tracking_method'] === 'serial') {
            throw new RuntimeException('Alokasi serial memerlukan pemilihan unit serial; endpoint alokasi lot tidak dapat digunakan.');
        }

        if ($policy['issue_strategy'] === 'manual') {
            throw new RuntimeException('Produk menggunakan alokasi manual; lot harus dipilih secara eksplisit.');
        }

        if ($policy['tracking_method'] === 'none') {
            $untracked = $this->db->table('inventory_balances')
                ->where('product_id', $productId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('location_id', $this->inventoryBalances->resolveLocationId(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) ($locationId ?? 0)
                ))
                ->where('batch_id', null)
                ->where('quantity_available >', 0)
                ->get()
                ->getRowArray();

            $available = (float) ($untracked['quantity_available'] ?? 0);
            if ($available + 0.0001 < $quantity) {
                throw new RuntimeException('Stok tersedia tidak mencukupi untuk produk ini.');
            }

            return [[
                'batch_id' => 0,
                'location_id' => (int) ($untracked['location_id'] ?? 0),
                'lot_id' => null,
                'lot_code' => null,
                'batch_number' => null,
                'expired_at' => null,
                'quantity' => $quantity,
                'unit_cost' => (float) ($untracked['unit_cost'] ?? 0),
            ]];
        }


        $resolvedLocationId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            (int) ($locationId ?? 0)
        );

        $orderBy = $policy['issue_strategy'] === 'fefo'
            ? 'pb.expired_at IS NULL ASC, pb.expired_at ASC, pb.id ASC'
            : 'pb.id ASC';

        $batches = $this->db->query(
            "SELECT
                pb.id,
                pb.lot_code,
                pb.batch_number,
                pb.expired_at,
                ib.quantity_available AS quantity_remaining,
                pb.unit_cost,
                ib.location_id
             FROM inventory_balances ib
             INNER JOIN product_batches pb
                ON pb.id = ib.batch_id
               AND pb.organization_id = ib.organization_id
               AND pb.organization_unit_id = ib.organization_unit_id
               AND pb.product_id = ib.product_id
             WHERE ib.product_id = ?
               AND ib.organization_id = ?
               AND ib.organization_unit_id = ?
               AND ib.location_id = ?
               AND ib.quantity_available > 0
               AND pb.status = 'available'
               AND (pb.expired_at IS NULL OR pb.expired_at >= CURDATE())
             ORDER BY {$orderBy}",
            [$productId, $tenant['organization_id'], $tenant['organization_unit_id'], $resolvedLocationId]
        )->getResultArray();

        $remaining = $quantity;
        $allocation = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $available = (float) $batch['quantity_remaining'];

            $allocated = min($available, $remaining);

            $allocation[] = [
                'batch_id'     => (int) $batch['id'],
                'location_id'  => (int) $batch['location_id'],
                'lot_id'       => (int) $batch['id'],
                'lot_code'     => $batch['lot_code'],
                'batch_number' => $batch['batch_number'],
                'expired_at'   => $batch['expired_at'],
                'quantity'     => $allocated,
                'unit_cost'    => (float) $batch['unit_cost'],
            ];

            $remaining -= $allocated;
        }

        if ($remaining > 0.0001) {
            throw new RuntimeException(
                'Stok tersedia tidak mencukupi untuk produk ini.'
            );
        }

        return $allocation;
    }

    /**
     * Generate an immutable internal identity for one inventory lot.
     * Supplier/manufacturer lot numbers remain optional descriptive data.
     */
    private function generateLotCode(): string
    {
        return 'LOT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
    }

    /**
     * Validate YYYY-MM-DD date.
     */
    private function isValidDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false
            && $parsed->format('Y-m-d') === $date;
    }
}


/**
 * $service = new InventoryService();

$result = $service->postGoodsReceipt(
    1,
    [
        1 => [
            [
                'batch_number' => 'BATCH-001',
                'expired_at'   => '2027-12-31',
                'quantity'     => 60,
            ],
            [
                'batch_number' => 'BATCH-002',
                'expired_at'   => '2028-06-30',
                'quantity'     => 40,
            ],
        ],
        2 => [
            [
                'batch_number' => 'BATCH-003',
                'expired_at'   => '2028-01-31',
                'quantity'     => 50,
            ],
        ],
    ],
    auth()->id()
);
 */
