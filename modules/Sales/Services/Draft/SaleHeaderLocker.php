<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Draft;

use CodeIgniter\Database\BaseConnection;
use Modules\Core\Exceptions\SaleAccessDeniedException;
use Modules\Core\Exceptions\SaleNotFoundException;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Support\BranchContextResolver;

/**
 * Lock header & item penjualan + validasi akses.
 *
 * Body identik dengan:
 * - SalesService::lockSaleHeader()
 * - SalesService::lockSaleItems()
 * - SalesService::assertSaleAccess()
 *
 * Tidak membuka transaksi. Semua method dipanggil dari dalam transaksi
 * yang dibuka SalesService.
 */
final class SaleHeaderLocker
{
    private BaseConnection $db;
    private BranchContextResolver $branchResolver;
    private SalesPolicy $policy;

    public function __construct(
        BaseConnection $db,
        BranchContextResolver $branchResolver,
        SalesPolicy $policy
    ) {
        $this->db = $db;
        $this->branchResolver = $branchResolver;
        $this->policy = $policy;
    }

    /**
     * Lock header & validasi akses. Body identik dengan lockSaleHeader().
     */
    public function lockHeader(int $saleId, int $userId): array
    {
        $branch = $this->branchResolver->resolve($userId);

        $sale = $this->db->query(
            'SELECT * FROM sales WHERE id = ? AND organization_id = ? FOR UPDATE',
            [$saleId, $branch['organization_id']]
        )->getRowArray();

        if (!$sale) {
            throw new SaleNotFoundException(
                'Transaksi penjualan tidak ditemukan.'
            );
        }

        $this->assertAccess($sale, $userId, true);

        return $sale;
    }

    /**
     * Lock item penjualan. Body identik dengan lockSaleItems().
     */
    public function lockItems(int $saleId): array
    {
        return $this->db->query(
            'SELECT *
             FROM sale_items
             WHERE sale_id = ?
             ORDER BY id ASC
             FOR UPDATE',
            [$saleId]
        )->getResultArray();
    }

    /**
     * Batas organisasi selalu ditegakkan. Mengubah transaksi hanya boleh dari
     * unit asalnya; membaca mengikuti SalesPolicy::$readScope.
     *
     * Body identik dengan assertSaleAccess().
     */
    public function assertAccess(
        array $sale,
        int $userId,
        bool $mutating
    ): void {
        $branch = $this->branchResolver->resolve($userId);

        if ((int) ($sale['organization_id'] ?? 0) !== $branch['organization_id']) {
            throw new SaleNotFoundException('Transaksi penjualan tidak ditemukan.');
        }

        $saleUnit = (int) ($sale['organization_unit_id'] ?? 0);

        if ($mutating) {
            if ($saleUnit !== $branch['unit_id']) {
                throw new SaleAccessDeniedException(
                    'Transaksi ini milik unit atau cabang lain. Pindah ke unit tersebut untuk melanjutkan.'
                );
            }
        } else {
            $allowed = $this->policy->readScope === 'memberships'
                ? $branch['visible_unit_ids']
                : [$branch['unit_id']];

            if (!in_array($saleUnit, $allowed, true)) {
                throw new SaleAccessDeniedException(
                    'Anda tidak berhak mengakses transaksi unit ini.'
                );
            }
        }

        // Hak baca mengikuti cakupan organisasi/unit. Hak mutasi selalu
        // dibatasi kepada pembuat transaksi agar kasir lain tidak dapat
        // mengubah, menahan, melanjutkan, membatalkan, atau mempostingnya.
        if (
            $mutating
            && (int) ($sale['created_by'] ?? 0) !== $userId
        ) {
            throw new SaleAccessDeniedException(
                'Transaksi ini dibuat oleh kasir lain dan tidak dapat diubah oleh akun Anda.'
            );
        }
    }
}
