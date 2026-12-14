<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\DocumentNumberService;
use Modules\Master\Services\ProductPriceResolver;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Draft\DraftCreator;
use Modules\Sales\Services\Draft\DraftUpdater;
use Modules\Sales\Services\Lifecycle\SaleStatusTransitioner;
use Modules\Sales\Services\Maintenance\SaleMaintenanceService;
use Modules\Sales\Services\Posting\SalePoster;
use Modules\Sales\Services\Query\SaleDetailQuery;
use Modules\Sales\Services\Query\SaleListQuery;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\IdempotencyService;
use Modules\Sales\Services\Support\NumberGenerator;
use Modules\Sales\Services\Support\TransactionManager;

/**
 * Facade publik SalesService.
 *
 * SEMUA signature publik identik dengan versi lama agar controller
 * tidak perlu diubah. Semua orkestrasi transaksi dilakukan di sini;
 * collaborator tidak membuka transaksi sendiri (Opsi A).
 */
class SalesService
{
    private SaleNumberService $saleNumberService;
    private BranchContextResolver $branchResolver;
    private TransactionManager $transaction;
    private IdempotencyService $idempotency;
    private NumberGenerator $numberGenerator;
    private DraftCreator $draftCreator;
    private DraftUpdater $draftUpdater;
    private SalePoster $poster;
    private SaleStatusTransitioner $lifecycle;
    private SaleListQuery $listQuery;
    private SaleDetailQuery $detailQuery;
    private SaleMaintenanceService $maintenance;

    public function __construct(
        SaleNumberService $saleNumberService,
        BranchContextResolver $branchResolver,
        TransactionManager $transaction,
        IdempotencyService $idempotency,
        NumberGenerator $numberGenerator,
        DraftCreator $draftCreator,
        DraftUpdater $draftUpdater,
        SalePoster $poster,
        SaleStatusTransitioner $lifecycle,
        SaleListQuery $listQuery,
        SaleDetailQuery $detailQuery,
        SaleMaintenanceService $maintenance
    ) {
        $this->saleNumberService = $saleNumberService;
        $this->branchResolver = $branchResolver;
        $this->transaction = $transaction;
        $this->idempotency = $idempotency;
        $this->numberGenerator = $numberGenerator;
        $this->draftCreator = $draftCreator;
        $this->draftUpdater = $draftUpdater;
        $this->poster = $poster;
        $this->lifecycle = $lifecycle;
        $this->listQuery = $listQuery;
        $this->detailQuery = $detailQuery;
        $this->maintenance = $maintenance;
    }

    /**
     * Backward-compatible constructor helper.
     * Controller lama yang masih memakai `new SalesService(...)` tetap jalan.
     *
     * Untuk kode baru, gunakan SalesServiceFactory::build().
     */
    public static function create(
        ?BaseConnection $db = null,
        ?SaleNumberService $saleNumberService = null,
        ?ProductPriceResolver $priceResolver = null,
        ?SalesPolicy $policy = null,
        ?Closure $clock = null,
        ?DocumentNumberService $documentNumbers = null
    ): self {
        return SalesServiceFactory::build(
            $db,
            $saleNumberService,
            $priceResolver,
            $policy,
            $clock,
            $documentNumbers
        );
    }

    // =========================================================
    // PUBLIC MUTATIONS
    // =========================================================

    public function reserveSaleNumber(
        string $reservationKey,
        int $userId,
        ?string $manualNumber = null
    ): array {
        if ($userId < 1) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        $reservationKey = trim($reservationKey);

        if ($reservationKey === '' || strlen($reservationKey) > 128) {
            throw new InvalidArgumentException(
                'Kunci reservasi nomor transaksi tidak valid.'
            );
        }

        $branch = $this->branchResolver->resolve($userId);

        return $this->saleNumberService->reserve(
            $reservationKey,
            $userId,
            $manualNumber,
            $branch['organization_id'],
            $branch['unit_id'],
            $branch['unit_code']
        );
    }

    public function createDraft(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        return $this->transaction->run(
            fn (): int => $this->draftCreator->create($data, $userId)
        );
    }

    public function updateDraft(
        int $saleId,
        array $data,
        int $userId,
        ?string $idempotencyKey = null
    ): int {
        if ($saleId < 1) {
            throw new InvalidArgumentException('Transaksi tidak valid.');
        }
        if ($userId < 1) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            return $this->transaction->run(
                fn (): int => $this->idempotency->run(
                    'update_draft',
                    $saleId,
                    $data,
                    $userId,
                    $idempotencyKey,
                    fn (): int => $this->draftUpdater->update(
                        $saleId,
                        $data,
                        $userId
                    )
                )
            );
        }

        return $this->transaction->run(
            fn (): int => $this->draftUpdater->update($saleId, $data, $userId)
        );
    }

    public function postSale(
        int $saleId,
        array $payment,
        int $userId,
        ?string $idempotencyKey = null
    ): bool {
        if ($saleId < 1) {
            throw new InvalidArgumentException('Transaksi tidak valid.');
        }
        if ($userId < 1) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        if ($idempotencyKey === null || trim($idempotencyKey) === '') {
            // Jalur kompatibilitas sementara.
            // Controller sebaiknya selalu mengirim Idempotency-Key.
            $this->transaction->run(function () use ($saleId, $payment, $userId): void {
                $this->poster->post($saleId, $payment, $userId);
            });

            return true;
        }

        $result = $this->transaction->run(
            fn (): int => $this->idempotency->run(
                'post_sale',
                $saleId,
                $payment,
                $userId,
                $idempotencyKey,
                function () use ($saleId, $payment, $userId): int {
                    $this->poster->post($saleId, $payment, $userId);

                    return $saleId;
                }
            )
        );

        return $result === $saleId;
    }

    public function checkout(
        array $data,
        array $payment,
        int $userId,
        ?string $idempotencyKey = null
    ): int {
        if ($userId < 1) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        $idempotencyKey = trim((string) $idempotencyKey);

        if ($idempotencyKey === '') {
            throw new InvalidArgumentException(
                'Idempotency-Key wajib dikirim.'
            );
        }

        if (strlen($idempotencyKey) > 128) {
            throw new InvalidArgumentException(
                'Idempotency-Key maksimal 128 karakter.'
            );
        }

        $branch = $this->branchResolver->resolve($userId);

        // Hash dari payload mentah klien ditambah unit aktif: key yang sama
        // dari unit berbeda dianggap payload berbeda.
        $payloadHash = $this->idempotency->checkoutPayloadHash(
            $data,
            $payment,
            $branch
        );

        return $this->transaction->run(function () use (
            $data,
            $payment,
            $userId,
            $idempotencyKey,
            $payloadHash,
            $branch
        ): int {
            // Panggil logika idempotency checkout lewat IdempotencyService
            // dengan callback yang menjalankan draft + post dalam transaksi
            // yang sama. Signature publik checkout dipertahankan.
            $saleId = $this->idempotency->runCheckout(
                $data,
                $payment,
                $userId,
                $idempotencyKey,
                $payloadHash,
                $branch,
                function () use ($data, $payment, $userId): int {
                    $saleId = $this->draftCreator->create($data, $userId);
                    $this->poster->post($saleId, $payment, $userId);

                    return $saleId;
                }
            );

            return $saleId;
        });
    }

    // =========================================================
    // LIFECYCLE
    // =========================================================

    public function holdSale(int $saleId, int $userId): bool
    {
        return $this->transaction->run(
            fn (): bool => $this->lifecycle->hold($saleId, $userId)
        );
    }

    public function resumeSale(int $saleId, int $userId): bool
    {
        return $this->transaction->run(
            fn (): bool => $this->lifecycle->resume($saleId, $userId)
        );
    }

    public function cancelSale(
        int $saleId,
        int $userId,
        bool $restoreHeld = false
    ): bool {
        return $this->transaction->run(
            fn (): bool => $this->lifecycle->cancel($saleId, $userId, $restoreHeld)
        );
    }

    // =========================================================
    // QUERIES
    // =========================================================

    public function getSales(array $filters, int $userId): array
    {
        return $this->listQuery->execute($filters, $userId);
    }

    public function getSaleDetail(int $saleId, int $userId): ?array
    {
        return $this->detailQuery->execute($saleId, $userId);
    }

    // =========================================================
    // MAINTENANCE
    // =========================================================

    public function abandonStaleReservations(): int
    {
        return $this->maintenance->abandonStaleReservations();
    }

    public function purgeOldSyncRequests(): int
    {
        return $this->maintenance->purgeOldSyncRequests();
    }

    // =========================================================
    // LEGACY
    // =========================================================

    /**
     * @deprecated Mem-bypass sistem reservasi. Gunakan reserveSaleNumber().
     */
    public function generateSaleNumber(): string
    {
        // return $this->numberGenerator->legacySaleNumber();
        return '';
    }
}
