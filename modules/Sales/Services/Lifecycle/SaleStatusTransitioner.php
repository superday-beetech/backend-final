<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Lifecycle;

use Closure;
use CodeIgniter\Database\BaseConnection;
use Modules\Core\Exceptions\ConflictException;
use Modules\Core\Exceptions\SaleNotFoundException;
use Modules\Sales\Services\Draft\SaleHeaderLocker;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Transisi status penjualan: hold, resume, cancel.
 *
 * Body identik dengan:
 * - SalesService::holdSale()
 * - SalesService::resumeSale()
 * - SalesService::cancelSale()
 * - SalesService::transitionStatus()
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (facade) via TransactionManager.
 */
final class SaleStatusTransitioner
{
    private BaseConnection $db;
    private BranchContextResolver $branchResolver;
    private SaleHeaderLocker $headerLocker;
    private SaleClock $clock;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        BranchContextResolver $branchResolver,
        SaleHeaderLocker $headerLocker,
        SaleClock $clock,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->branchResolver = $branchResolver;
        $this->headerLocker = $headerLocker;
        $this->clock = $clock;
        $this->validator = $validator;
    }

    public function hold(int $saleId, int $userId): bool
    {
        return $this->transition(
            $saleId,
            $userId,
            ['draft'],
            static fn (): string => 'held',
            'Transaksi tidak dapat ditahan.'
        );
    }

    public function resume(int $saleId, int $userId): bool
    {
        return $this->transition(
            $saleId,
            $userId,
            ['held'],
            static fn (): string => 'draft',
            'Transaksi tidak dapat dilanjutkan.'
        );
    }

    /**
     * @param bool $restoreHeld Dipertahankan demi kompatibilitas: draft
     *        dikembalikan ke 'held' alih-alih dibatalkan. Untuk menahan
     *        draft gunakan hold().
     */
    public function cancel(
        int $saleId,
        int $userId,
        bool $restoreHeld = false
    ): bool {
        return $this->transition(
            $saleId,
            $userId,
            ['draft', 'held'],
            static fn (string $current): string =>
                ($restoreHeld && $current === 'draft') ? 'held' : 'cancelled',
            'Hanya transaksi draft atau held yang dapat dibatalkan.'
        );
    }

    private function transition(
        int $saleId,
        int $userId,
        array $allowedFrom,
        Closure $resolveTarget,
        string $errorMessage
    ): bool {
        $this->validator->assertPositiveId($saleId, 'Transaksi');
        $this->validator->assertPositiveId($userId, 'Pengguna');

        $branch = $this->branchResolver->resolve($userId);

        $sale = $this->db->query(
            'SELECT id, status, created_by, organization_id, organization_unit_id
             FROM sales
             WHERE id = ?
               AND organization_id = ?
               AND organization_unit_id = ?
             FOR UPDATE',
            [$saleId, $branch['organization_id'], $branch['unit_id']]
        )->getRowArray();

        if (!$sale) {
            throw new SaleNotFoundException(
                'Transaksi penjualan tidak ditemukan.'
            );
        }

        $this->headerLocker->assertAccess($sale, $userId, true);

        if (!in_array($sale['status'], $allowedFrom, true)) {
            throw new ConflictException($errorMessage);
        }

        $updated = $this->db->table('sales')
            ->where('id', $saleId)
            ->where('organization_id', $branch['organization_id'])
            ->where('organization_unit_id', $branch['unit_id'])
            ->where('status', $sale['status'])
            ->update([
                'status'     => $resolveTarget($sale['status']),
                'updated_by' => $userId,
                'updated_at' => $this->clock->nowString(),
            ]);

        if (!$updated || $this->db->affectedRows() !== 1) {
            throw new RuntimeException(
                'Status transaksi gagal diperbarui.'
            );
        }

        return true;
    }
}
