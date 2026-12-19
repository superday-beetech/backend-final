<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Query;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\SaleValidator;

/**
 * Query daftar penjualan dengan filter & pagination.
 *
 * Body identik dengan SalesService::getSales().
 *
 * Read-only — tidak perlu transaksi.
 */
final class SaleListQuery
{
    private const SALE_STATUSES = [
        'draft',
        'held',
        'posted',
        'cancelled',
    ];

    private BaseConnection $db;
    private BranchContextResolver $branchResolver;
    private SalesPolicy $policy;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        BranchContextResolver $branchResolver,
        SalesPolicy $policy,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->branchResolver = $branchResolver;
        $this->policy = $policy;
        $this->validator = $validator;
    }

    public function execute(array $filters, int $userId): array
    {
        $page = $this->validator->positiveInteger(
            $filters['page'] ?? 1,
            'Halaman',
            1
        );

        $perPage = min(
            100,
            $this->validator->positiveInteger(
                $filters['per_page'] ?? 10,
                'Jumlah data per halaman',
                10
            )
        );

        $offset = ($page - 1) * $perPage;

        $builder = $this->db->table('sales s')
            ->select('s.*, c.name AS customer_name, cs.shift_number AS cashier_shift_number, cs.cashier_user_id AS cashier_user_id')
            ->join(
                'customers c',
                'c.id = s.customer_id AND (c.organization_id IS NULL OR c.organization_id = s.organization_id)',
                'left',
                false
            )
            ->join('cashier_shifts cs', 'cs.id = s.cashier_shift_id AND cs.organization_id = s.organization_id AND cs.organization_unit_id = s.organization_unit_id', 'left', false);

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $builder->groupStart()
                ->like('s.sale_number', $search)
                ->orLike('c.name', $search)
                ->groupEnd();
        }

        $status = trim((string) ($filters['status'] ?? ''));
        $branch = $this->branchResolver->resolve($userId);

        $units = $this->policy->readScope === 'memberships'
            ? $branch['visible_unit_ids']
            : [$branch['unit_id']];

        $builder->where('s.organization_id', $branch['organization_id'])
            ->whereIn('s.organization_unit_id', $units);

        $cashierScope = trim((string) ($filters['cashier_scope'] ?? ''));
        if ($cashierScope !== '' && $cashierScope !== 'mine') {
            throw new InvalidArgumentException('Cakupan riwayat kasir tidak valid.');
        }
        if ($cashierScope === 'mine') {
            // Riwayat POS dibatasi pada shift yang sedang terbuka milik kasir ini.
            // Jika tidak ada shift aktif, hasil wajib kosong (bukan seluruh riwayat lama).
            $activeShift = $this->db->table('cashier_shifts')
                ->select('id')
                ->where('organization_id', $branch['organization_id'])
                ->where('organization_unit_id', $branch['unit_id'])
                ->where('cashier_user_id', $userId)
                ->where('status', 'open')
                ->get()
                ->getRowArray();

            $builder->whereIn('s.status', ['posted', 'held']);
            if ($activeShift) {
                $builder->where('s.cashier_shift_id', (int) $activeShift['id']);
            } else {
                $builder->where('s.id', 0);
            }
        }
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        foreach ([$dateFrom, $dateTo] as $date) {
            if ($date !== '') {
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                    throw new InvalidArgumentException('Rentang tanggal harus menggunakan format YYYY-MM-DD.');
                }
            }
        }
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh melebihi tanggal akhir.');
        }
        if ($dateFrom !== '') $builder->where('s.sale_date >=', $dateFrom . ' 00:00:00');
        if ($dateTo !== '') $builder->where('s.sale_date <=', $dateTo . ' 23:59:59');

        $cashierId = (int) ($filters['cashier_id'] ?? 0);
        if ($cashierId < 0) throw new InvalidArgumentException('Filter kasir tidak valid.');
        if ($cashierId > 0) {
            $builder->groupStart()
                ->where('s.created_by', $cashierId)
                ->orWhere('cs.cashier_user_id', $cashierId)
                ->groupEnd();
        }

        $shiftId = (int) ($filters['shift_id'] ?? 0);
        if ($shiftId < 0) throw new InvalidArgumentException('Filter shift tidak valid.');
        if ($shiftId > 0) $builder->where('s.cashier_shift_id', $shiftId);

        if ($status !== '') {
            if (!in_array($status, self::SALE_STATUSES, true)) {
                throw new InvalidArgumentException(
                    'Filter status penjualan tidak valid.'
                );
            }

            $builder->where('s.status', $status);
        }

        $total = (clone $builder)->countAllResults();

        $data = $builder
            ->orderBy('s.id', 'DESC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total'        => $total,
                'last_page'    => max(
                    1,
                    (int) ceil($total / $perPage)
                ),
            ],
        ];
    }
}
