<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Query;

use Config\Database;
use InvalidArgumentException;
use DateTimeImmutable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryScopeService;
use Modules\Inventory\Services\Support\InventoryTenantContext;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;

class InventoryMovementQueryService
{
    use InventoryValidationHelpers;

    protected $db;

    private InventoryBalanceService $inventoryBalances;
    private InventoryTenantContext $tenant;
    private InventoryScopeService $scope;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->tenant = new InventoryTenantContext();
        $this->scope = new InventoryScopeService($this->db);
    }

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

        $tenant = $this->tenant->current();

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
                . ' AND ' . $this->scope->batchScopeSql('pb', $tenant['organization_unit_id']),
                'left',
                false
            );

        if (!empty($filters['location_id'])) {
            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $builder->whereIn('sm.location_id', $this->resolveLocationScopeIds($tenant, $locationId));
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

        /*    $countBuilder = clone $builder;
           $countBuilder->;
           $countBuilder->orderBy('', '');
           $countBuilder->select('COUNT(DISTINCT sm.id) AS total', false);
           $countRow = $countBuilder->get()->getRowArray();
           $total = (int) ($countRow['total'] ?? 0); */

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
}
