<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Query;

use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\InventoryScopeService;
use Modules\Inventory\Services\Support\InventoryTenantContext;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;

class InventoryQueryService
{
    use InventoryValidationHelpers;

    protected $db;

    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;
    private InventoryTenantContext $tenant;
    private InventoryScopeService $scope;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->inventoryPolicies = new InventoryPolicyService($this->db);
        $this->tenant = new InventoryTenantContext();
        $this->scope = new InventoryScopeService($this->db);
    }

    public function getStockOverview(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));
        $tenant = $this->tenant->current();

        $locationId = isset($filters['location_id']) && $filters['location_id'] !== ''
            ? $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            )
            : null;

        $locationScopeIds = $locationId !== null
            ? (!empty($filters['exact_location']) ? [$locationId] : $this->resolveLocationScopeIds($tenant, $locationId))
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
            $countBuilder->whereIn('ib.location_id', $locationScopeIds);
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
                MAX(u.abbreviation) AS unit,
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
                COUNT(DISTINCT pb.id) AS batch_count,
                COALESCE(SUM(ib.quantity_on_hand * ib.unit_cost), 0) AS weighted_average_stock_value,
                COALESCE((
                    SELECT SUM(il.quantity_on_hand * il.unit_cost)
                    FROM inventory_layers il
                    WHERE il.organization_id = " . (int) $tenant['organization_id'] . "
                      AND il.organization_unit_id = " . (int) $tenant['organization_unit_id'] . "
                      AND il.product_id = p.id
                      AND il.quantity_on_hand > 0
                      " . ($locationScopeIds !== null ? ' AND il.location_id IN (' . implode(',', array_map('intval', $locationScopeIds)) . ')' : '') . "
                ), 0) AS fifo_stock_value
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
            ->join('units u', 'u.id = p.unit_id', 'left')
            ->join(
                'product_batches pb',
                'pb.id = ib.batch_id'
                . ' AND pb.organization_id = ib.organization_id'
                . ' AND (pb.organization_unit_id IS NULL OR pb.organization_unit_id = ib.organization_unit_id)',
                'left',
                false
            );

        $builder->groupStart()
            ->where('p.organization_id', $tenant['organization_id'])
            ->orWhere('p.organization_id IS NULL', null, false)
            ->groupEnd();

        if ($locationId !== null) {
            $builder->whereIn('ib.location_id', $locationScopeIds);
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
            $item['costing_method'] = $policy['costing_method'];
            $item['stock_value'] = (float) (
                $policy['costing_method'] === 'weighted_average'
                    ? $item['weighted_average_stock_value']
                    : $item['fifo_stock_value']
            );
            unset($item['weighted_average_stock_value'], $item['fifo_stock_value']);
        }
        unset($item);

        return [
            'items' => $items,
            'pagination' => $this->paginationData(
                $page,
                $perPage,
                $total
            ),
            'summary' => ($filters['include_summary'] ?? true)
                ? $this->getStockValuationSummary($tenant, $locationScopeIds, $search)
                : null,
        ];
    }

    /**
     * Detailed inventory valuation by product, location and batch identity.
     * FIFO values are derived from remaining cost layers; weighted average
     * values use the moving-average unit cost on the balance row.
     */
    public function getStockValuation(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 25)));
        $search = trim((string) ($filters['search'] ?? ''));
        $tenant = $this->tenant->current();

        $locationId = isset($filters['location_id']) && $filters['location_id'] !== ''
            ? $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            )
            : null;
        $locationIds = $locationId !== null
            ? (!empty($filters['exact_location']) ? [$locationId] : $this->resolveLocationScopeIds($tenant, $locationId))
            : null;

        $count = $this->db->table('inventory_balances ib')
            ->join('products p', 'p.id = ib.product_id')
            ->where('ib.organization_id', $tenant['organization_id'])
            ->where('ib.organization_unit_id', $tenant['organization_unit_id'])
            ->where('ib.quantity_on_hand !=', 0);
        $count->groupStart()
            ->where('p.organization_id', $tenant['organization_id'])
            ->orWhere('p.organization_id IS NULL', null, false)
        ->groupEnd();
        if ($locationIds !== null) {
            $count->whereIn('ib.location_id', $locationIds);
        }
        if ($search !== '') {
            $count->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->orLike('p.name', $search)
            ->groupEnd();
        }
        $total = (int) ($count->select('COUNT(*) AS total', false)->get()->getRowArray()['total'] ?? 0);

        $builder = $this->db->table('inventory_balances ib')
            ->select("
                ib.id AS balance_id,
                ib.product_id,
                ib.location_id,
                ib.batch_id,
                ib.quantity_on_hand,
                ib.quantity_reserved,
                ib.quantity_available,
                ib.unit_cost AS average_unit_cost,
                ib.updated_at,
                p.sku,
                p.barcode,
                p.name AS product_name,
                l.location_code,
                l.location_name,
                pb.batch_number,
                pb.lot_code,
                pb.serial_number,
                pb.expired_at,
                pb.status AS batch_status
            ")
            ->join('products p', 'p.id = ib.product_id')
            ->join('inventory_locations l', 'l.id = ib.location_id')
            ->join(
                'product_batches pb',
                'pb.id = ib.batch_id AND pb.product_id = ib.product_id'
                    . ' AND pb.organization_id = ib.organization_id'
                    . ' AND (pb.organization_unit_id IS NULL OR pb.organization_unit_id = ib.organization_unit_id)',
                'left',
                false
            )
            ->where('ib.organization_id', $tenant['organization_id'])
            ->where('ib.organization_unit_id', $tenant['organization_unit_id'])
            ->where('ib.quantity_on_hand !=', 0);
        $builder->groupStart()
            ->where('p.organization_id', $tenant['organization_id'])
            ->orWhere('p.organization_id IS NULL', null, false)
        ->groupEnd();
        if ($locationIds !== null) {
            $builder->whereIn('ib.location_id', $locationIds);
        }
        if ($search !== '') {
            $builder->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->orLike('p.name', $search)
            ->groupEnd();
        }

        $items = $builder
            ->orderBy('p.name', 'ASC')
            ->orderBy('l.location_name', 'ASC')
            ->orderBy('ib.batch_id', 'ASC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        $productIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['product_id'],
            $items
        )));
        $layerMap = [];
        if ($productIds !== []) {
            $layerBuilder = $this->db->table('inventory_layers')
                ->select('product_id, location_id, batch_id,'
                    . ' SUM(quantity_on_hand) AS layer_quantity,'
                    . ' SUM(quantity_on_hand * unit_cost) AS layer_value,'
                    . ' COUNT(*) AS layer_count', false)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->whereIn('product_id', $productIds)
                ->groupBy('product_id, location_id, batch_id');
            if ($locationIds !== null) {
                $layerBuilder->whereIn('location_id', $locationIds);
            }
            foreach ($layerBuilder->get()->getResultArray() as $layer) {
                $key = (int) $layer['product_id'] . ':' . (int) $layer['location_id'] . ':' . ($layer['batch_id'] === null ? 'null' : (string) $layer['batch_id']);
                $layerMap[$key] = $layer;
            }
        }

        foreach ($items as &$item) {
            $productId = (int) $item['product_id'];
            $location = (int) $item['location_id'];
            $batchKey = $item['batch_id'] === null ? 'null' : (string) $item['batch_id'];
            $key = $productId . ':' . $location . ':' . $batchKey;
            $layer = $layerMap[$key] ?? [
                'layer_quantity' => 0,
                'layer_value' => 0,
                'layer_count' => 0,
            ];
            $policy = $this->inventoryPolicies->resolve(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $productId
            );
            $quantity = (float) $item['quantity_on_hand'];
            $averageUnitCost = (float) $item['average_unit_cost'];
            $layerQuantity = (float) $layer['layer_quantity'];
            $layerValue = (float) $layer['layer_value'];
            $isAverage = $policy['costing_method'] === 'weighted_average';
            $stockValue = $isAverage ? $quantity * $averageUnitCost : $layerValue;

            $item['tracking_method'] = $policy['tracking_method'];
            $item['issue_strategy'] = $policy['issue_strategy'];
            $item['costing_method'] = $policy['costing_method'];
            $item['quantity_on_hand'] = round($quantity, 3);
            $item['quantity_reserved'] = round((float) $item['quantity_reserved'], 3);
            $item['quantity_available'] = round((float) $item['quantity_available'], 3);
            $item['unit_cost'] = round(
                $isAverage ? $averageUnitCost : ($layerQuantity > 0 ? $layerValue / $layerQuantity : 0),
                6
            );
            $item['stock_value'] = round($stockValue, 2);
            $item['layer_quantity'] = round($layerQuantity, 3);
            $item['layer_value'] = round($layerValue, 2);
            $item['layer_count'] = (int) $layer['layer_count'];
            $item['quantity_reconciliation_difference'] = round($quantity - $layerQuantity, 3);
            $item['valuation_status'] = abs($quantity - $layerQuantity) > 0.0005 ? 'needs_reconciliation' : 'reconciled';
            $item['batch_id'] = $item['batch_id'] !== null ? (int) $item['batch_id'] : null;
            $item['balance_id'] = (int) $item['balance_id'];
            unset($item['average_unit_cost']);
        }
        unset($item);

        return [
            'items' => $items,
            'pagination' => $this->paginationData($page, $perPage, $total),
            'summary' => $this->getStockValuationSummary($tenant, $locationIds, $search),
        ];
    }

    /**
     * Global valuation totals for the active tenant/filter, independent of
     * pagination. FIFO uses remaining valuation layers; weighted average uses
     * the moving-average unit cost stored on the location/batch balance.
     */
    private function getStockValuationSummary(array $tenant, ?array $locationIds, string $search = ''): array
    {
        $products = $this->db->table('products p')
            ->select('p.id')
            ->groupStart()
                ->where('p.organization_id', $tenant['organization_id'])
                ->orWhere('p.organization_id IS NULL', null, false)
            ->groupEnd();
        if ($search !== '') {
            $products->groupStart()
                ->like('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->orLike('p.name', $search)
                ->groupEnd();
        }
        $productIds = array_map(
            'intval',
            array_column($products->get()->getResultArray(), 'id')
        );
        if ($productIds === []) {
            return [
                'product_count' => 0,
                'quantity_on_hand' => 0,
                'quantity_available' => 0,
                'stock_value' => 0,
                'fifo_stock_value' => 0,
                'weighted_average_stock_value' => 0,
                'fifo_product_count' => 0,
                'weighted_average_product_count' => 0,
            ];
        }

        $balances = $this->db->table('inventory_balances')
            ->select('product_id, SUM(quantity_on_hand * unit_cost) AS average_value, SUM(quantity_on_hand) AS quantity_on_hand, SUM(quantity_available) AS quantity_available', false)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->whereIn('product_id', $productIds);
        if ($locationIds !== null) {
            $balances->whereIn('location_id', $locationIds);
        }
        $balanceRows = $balances->groupBy('product_id')->get()->getResultArray();

        $layers = $this->db->table('inventory_layers')
            ->select('product_id, SUM(quantity_on_hand * unit_cost) AS fifo_value', false)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('quantity_on_hand >', 0)
            ->whereIn('product_id', $productIds);
        if ($locationIds !== null) {
            $layers->whereIn('location_id', $locationIds);
        }
        $layerRows = $layers->groupBy('product_id')->get()->getResultArray();

        $averageByProduct = [];
        $fifoByProduct = [];
        $quantityOnHand = 0.0;
        $quantityAvailable = 0.0;
        foreach ($balanceRows as $row) {
            $productId = (int) $row['product_id'];
            $averageByProduct[$productId] = (float) $row['average_value'];
            $quantityOnHand += (float) $row['quantity_on_hand'];
            $quantityAvailable += (float) $row['quantity_available'];
        }
        foreach ($layerRows as $row) {
            $fifoByProduct[(int) $row['product_id']] = (float) $row['fifo_value'];
        }

        $totalValue = 0.0;
        $fifoValue = 0.0;
        $averageValue = 0.0;
        $fifoProducts = 0;
        $averageProducts = 0;
        $productIds = array_unique(array_merge(array_keys($averageByProduct), array_keys($fifoByProduct)));
        foreach ($productIds as $productId) {
            $policy = $this->inventoryPolicies->resolve(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $productId
            );
            $productAverage = $averageByProduct[$productId] ?? 0.0;
            $productFifo = $fifoByProduct[$productId] ?? 0.0;
            if ($policy['costing_method'] === 'weighted_average') {
                $totalValue += $productAverage;
                $averageValue += $productAverage;
                $averageProducts++;
            } else {
                $totalValue += $productFifo;
                $fifoValue += $productFifo;
                $fifoProducts++;
            }
        }

        return [
            'product_count' => count($productIds),
            'quantity_on_hand' => round($quantityOnHand, 3),
            'quantity_available' => round($quantityAvailable, 3),
            'stock_value' => round($totalValue, 2),
            'fifo_stock_value' => round($fifoValue, 2),
            'weighted_average_stock_value' => round($averageValue, 2),
            'fifo_product_count' => $fifoProducts,
            'weighted_average_product_count' => $averageProducts,
        ];
    }

    /**
     * A warehouse filter includes all descendant racks/bins so reporting
     * rolls up physical stock stored below the selected parent location.
     */
    private function resolveLocationScopeIds(array $tenant, int $rootLocationId): array
    {
        $rows = $this->db->table('inventory_locations')
            ->select('id, parent_location_id')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getResultArray();

        $children = [];
        foreach ($rows as $row) {
            $parentId = $row['parent_location_id'] !== null ? (int) $row['parent_location_id'] : 0;
            $children[$parentId][] = (int) $row['id'];
        }

        $result = [];
        $queue = [$rootLocationId];
        while ($queue !== []) {
            $current = array_shift($queue);
            if (in_array($current, $result, true)) {
                continue;
            }
            $result[] = $current;
            foreach ($children[$current] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }
        return $result;
    }

    public function getProductPolicy(int $productId): array
    {
        if ($productId < 1) {
            throw new InvalidArgumentException('Product ID inventory tidak valid.');
        }
        $tenant = $this->tenant->current();
        return ['product_id' => $productId] + $this->inventoryPolicies->resolve(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $productId
        );
    }

    public function getBatches(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $tenant = $this->tenant->current();

        $builder = $this->db->table('product_batches pb')
             ->join('products p', 'p.id = pb.product_id')
            ->select('
                pb.*,
                p.sku,
                p.barcode,
                p.name AS product_name
            ');
        $this->scope->applyBatchScope($builder, 'pb', $tenant['organization_id'], $tenant['organization_unit_id']);

        if (isset($filters['location_id']) && $filters['location_id'] !== '') {
            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $locationIds = !empty($filters['exact_location'])
                ? [$locationId]
                : $this->resolveLocationScopeIds($tenant, $locationId);
            $balanceScope = $this->db->table('inventory_balances')
                ->select('batch_id, SUM(quantity_on_hand) AS location_quantity, SUM(quantity_available) AS location_available', false)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->whereIn('location_id', $locationIds)
                ->groupBy('batch_id');
            $builder->join(
                '(' . $balanceScope->getCompiledSelect() . ') ib',
                'ib.batch_id = pb.id',
                'inner',
                false
            )
                ->select('ib.location_quantity, ib.location_available');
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
        $tenant = $this->tenant->current();
        $org = $tenant['organization_id'];
        $unit = $tenant['organization_unit_id'];
        $builder = $this->db->table('product_batches pb');

        $this->scope->applyBatchScope($builder, 'pb', $org, $unit);

        $batch = $builder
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

        $tenant = $this->tenant->current();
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
                'batch_id' => null,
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
                AND (pb.organization_unit_id IS NULL OR pb.organization_unit_id = ib.organization_unit_id)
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
}
