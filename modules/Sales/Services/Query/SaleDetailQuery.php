<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Query;

use CodeIgniter\Database\BaseConnection;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Draft\SaleHeaderLocker;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\SaleValidator;

/**
 * Query detail penjualan (header + item + biaya tambahan).
 *
 * Body identik dengan SalesService::getSaleDetail().
 *
 * Read-only — tidak perlu transaksi.
 */
final class SaleDetailQuery
{
    private BaseConnection $db;
    private BranchContextResolver $branchResolver;
    private SalesPolicy $policy;
    private SaleHeaderLocker $headerLocker;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        BranchContextResolver $branchResolver,
        SalesPolicy $policy,
        SaleHeaderLocker $headerLocker,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->branchResolver = $branchResolver;
        $this->policy = $policy;
        $this->headerLocker = $headerLocker;
        $this->validator = $validator;
    }

    /**
     * @param int $userId Kebijakan akses transaksi selalu diterapkan.
     */
    public function execute(int $saleId, int $userId, bool $cashierOnly = false): ?array
    {
        $this->validator->assertPositiveId($userId, 'Pengguna');

        if ($saleId < 1) {
            return null;
        }

        $branch = $this->branchResolver->resolve($userId);
        $allowedUnits = $this->policy->readScope === 'memberships'
            ? $branch['visible_unit_ids']
            : [$branch['unit_id']];

        $sale = $this->db->table('sales s')
            ->select('s.*, c.name AS customer_name, cs.shift_number AS cashier_shift_number, cs.cashier_user_id AS cashier_user_id')
            ->join(
                'customers c',
                'c.id = s.customer_id AND (c.organization_id IS NULL OR c.organization_id = s.organization_id)',
                'left',
                false
            )
            ->join('cashier_shifts cs', 'cs.id = s.cashier_shift_id AND cs.organization_id = s.organization_id AND cs.organization_unit_id = s.organization_unit_id', 'left', false)
            ->where('s.id', $saleId)
            ->where('s.organization_id', $branch['organization_id'])
            ->whereIn('s.organization_unit_id', $allowedUnits)
            ->get()
            ->getRowArray();

        if (!$sale) {
            return null;
        }

        $this->headerLocker->assertAccess($sale, $userId, false);

        if ($cashierOnly) {
            // Detail POS hanya boleh dibuka selama transaksi termasuk shift aktif kasir.
            $activeShift = $this->db->table('cashier_shifts')
                ->select('id')
                ->where('organization_id', $branch['organization_id'])
                ->where('organization_unit_id', $branch['unit_id'])
                ->where('cashier_user_id', $userId)
                ->where('status', 'open')
                ->get()
                ->getRowArray();

            if (
                !$activeShift
                || (int) ($sale['cashier_shift_id'] ?? 0) !== (int) $activeShift['id']
                || !in_array((string) ($sale['status'] ?? ''), ['posted', 'held'], true)
            ) {
                return null;
            }
        }

        $batchUnitCondition = $this->policy->allowUnassignedStock
            ? '(pb.organization_unit_id = ' . (int) $sale['organization_unit_id']
                . ' OR pb.organization_unit_id IS NULL)'
            : 'pb.organization_unit_id = ' . (int) $sale['organization_unit_id'];

        $sale['items'] = $this->db->table('sale_items si')
            ->select('
                si.*,
                p.name AS product_name,
                p.sku,
                p.barcode,
                pb.batch_number,
                pb.expired_at,
                u.name AS unit_name,
                u.abbreviation AS unit_abbreviation
            ')
            ->join('products p', 'p.id = si.product_id')
            ->join(
                'product_batches pb',
                'pb.id = si.batch_id'
                    . ' AND pb.organization_id = ' . (int) $sale['organization_id']
                    . ' AND ' . $batchUnitCondition,
                'left',
                false
            )
            ->join('units u', 'u.id = si.unit_id')
            ->where('si.sale_id', $saleId)
            ->orderBy('si.id', 'ASC')
            ->get()
            ->getResultArray();

        $sale['additional_charges'] = $this->db
            ->table('sale_additional_charges')
            ->where('sale_id', $saleId)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $sale['additional_charges_total'] = round(
            array_sum(
                array_map(
                    static fn (array $charge): float =>
                        (float) $charge['amount'],
                    $sale['additional_charges']
                )
            ),
            2
        );

        return $sale;
    }
}
