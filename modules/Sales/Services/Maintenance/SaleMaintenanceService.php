<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Maintenance;

use CodeIgniter\Database\BaseConnection;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\SaleNumberService;
use Modules\Sales\Services\Support\SaleClock;

/**
 * Job maintenance terjadwal.
 *
 * Body identik dengan:
 * - SalesService::abandonStaleReservations()
 * - SalesService::purgeOldSyncRequests()
 *
 * Kedua method TIDAK memakai transaksi di kode asli
 * (purgeOldSyncRequests memakai loop DELETE ... LIMIT 1000),
 * jadi tidak perlu TransactionManager.
 */
final class SaleMaintenanceService
{
    private BaseConnection $db;
    private SaleNumberService $saleNumberService;
    private SalesPolicy $policy;
    private SaleClock $clock;

    public function __construct(
        BaseConnection $db,
        SaleNumberService $saleNumberService,
        SalesPolicy $policy,
        SaleClock $clock
    ) {
        $this->db = $db;
        $this->saleNumberService = $saleNumberService;
        $this->policy = $policy;
        $this->clock = $clock;
    }

    /**
     * Batalkan reservasi nomor yang menggantung melebihi TTL.
     */
    public function abandonStaleReservations(): int
    {
        return $this->saleNumberService->abandonStale(
            $this->policy->reservationTtlHours
        );
    }

    /**
     * Hapus kunci idempotensi lama yang sudah terikat ke transaksi.
     */
    public function purgeOldSyncRequests(): int
    {
        $cutoff = $this->clock->now()
            ->modify('-' . max(1, $this->policy->syncRequestRetentionDays) . ' days')
            ->format('Y-m-d H:i:s');

        $total = 0;

        do {
            $this->db->query(
                'DELETE FROM sale_sync_requests
                 WHERE sale_id IS NOT NULL
                   AND created_at < ?
                 LIMIT 1000',
                [$cutoff]
            );

            $deleted = (int) $this->db->affectedRows();
            $total += $deleted;
        } while ($deleted === 1000);

        return $total;
    }
}
