<?php

declare(strict_types=1);

namespace Modules\Sales\Controllers\API\V1;

use App\Core\ApiController;
use Config\Database;
use Modules\Core\Services\OrganizationContextService;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use InvalidArgumentException;
use Modules\Core\Exceptions\BusinessRuleException;
use Modules\Core\Exceptions\ConflictException;
use Modules\Core\Exceptions\InsufficientStockException;
use Modules\Core\Exceptions\SaleAccessDeniedException;
use Modules\Core\Exceptions\SaleNotFoundException;
use Modules\Sales\Services\SalesService;
use Modules\Sales\Services\SalesServiceFactory;
use Modules\Sales\Services\SalesPolicyConfigurationService;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Dompdf\Options;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Modules\Core\Exceptions\DomainException as CoreDomainException;

class SalesApiController extends ApiController
{
    protected SalesService $salesService;

    private string $requestId = '';

    private const SETTLEMENT_MODES = [
        'paid',
        'partial',
        'receivable',
    ];

    private const PAYMENT_METHODS = [
        'cash',
        'transfer',
        'qris',
        'debit',
        'credit',
        'other',
    ];

    // Sama dengan batas di SaleNumberService::MAX_NUMBER_LENGTH.
    private const MAX_MANUAL_NUMBER_LENGTH = 50;

    public function initController(
        RequestInterface $request,
        ResponseInterface $response,
        LoggerInterface $logger
    ) {
        parent::initController($request, $response, $logger);

        $this->initRequestId();

        $this->salesService = SalesServiceFactory::build();
    }

    public function policyConfiguration(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        try {
            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $organizationId = (int) ($context['organization']['id'] ?? 0);
            $unitId = (int) ($context['unit']['id'] ?? 0);

            if ($organizationId < 1) {
                throw new InvalidArgumentException('Konteks organisasi aktif wajib dipilih.');
            }

            $configuration = (new SalesPolicyConfigurationService(Database::connect('apps')))
                ->getConfiguration($organizationId, $unitId > 0 ? $unitId : null);

            return $this->apiOk(
                $configuration,
                'Konfigurasi kebijakan Sales berhasil dimuat.'
            );
        } catch (Throwable $exception) {
            return $this->handleException($exception);
        }
    }

    // =========================================================
    // GET /api/v1/sales/sales-api
    // =========================================================
    public function index()
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        try {
            $result = $this->salesService->getSales([
    'page'     => $this->request->getGet('page'),
    'per_page' => $this->request->getGet('per_page'),
    'search'   => $this->request->getGet('search'),
    'status'   => $this->request->getGet('status'),
    'date_from' => $this->request->getGet('date_from'),
    'date_to' => $this->request->getGet('date_to'),
    'cashier_id' => $this->request->getGet('cashier_id'),
    'shift_id' => $this->request->getGet('shift_id'),
    'cashier_scope' => $this->request->getGet('cashier_scope'),
], $userId);

            return $this->apiOk(
                $result,
                'Data penjualan berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'index',
                $e,
                'Gagal memuat data penjualan.'
            );
        }
    }

    // =========================================================
    // GET /api/v1/sales/sales-api/{id}
    // =========================================================
    public function show($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        try {
            $sale = $this->salesService->getSaleDetail(
                $saleId,
                $userId,
                $this->request->getGet('cashier_scope') === 'mine'
            );

            if (!$sale) {
                return $this->apiFail(
                    ApiErrorCode::NOT_FOUND,
                    'Data penjualan tidak ditemukan.'
                );
            }

            return $this->apiOk(
                $sale,
                'Detail penjualan berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'show',
                $e,
                'Gagal memuat detail penjualan.',
                ['sale_id' => $saleId]
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api
    // =========================================================
    public function create()
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        if (
            !isset($data['items'])
            || !is_array($data['items'])
            || $data['items'] === []
        ) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Minimal satu item diperlukan.'
            );
        }

        if ($denied = $this->authorizeSaleInput($data, [], $userId)) {
            return $denied;
        }

        try {
            $saleId = $this->salesService->createDraft(
                $data,
                $userId
            );

            $sale = $this->salesService->getSaleDetail(
                $saleId,
                $userId
            );

            if (!$sale) {
                $this->logError(
                    'create.detail',
                    new RuntimeException(
                        'Draft berhasil dibuat tetapi detail tidak ditemukan.'
                    ),
                    ['sale_id' => $saleId]
                );

                return $this->apiFail(
                    ApiErrorCode::INTERNAL_SERVER_ERROR,
                    'Draft berhasil diproses tetapi detail gagal dimuat.'
                );
            }

            return $this->apiOk(
                $sale,
                'Draft penjualan berhasil dibuat.',
                201
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'create',
                $e,
                'Terjadi kesalahan saat membuat penjualan.'
            );
        }
    }



    // =========================================================
    // PUT /api/v1/sales/sales-api/{id}
    // UPDATE DRAFT
    // =========================================================
    public function update($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        if (
            !isset($data['items'])
            || !is_array($data['items'])
            || $data['items'] === []
        ) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Minimal satu item diperlukan.'
            );
        }

        $idempotencyKey = $this->getIdempotencyKey();

        if ($idempotencyKey === null) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Idempotency-Key wajib dikirim.'
            );
        }

        if (!$this->isValidIdempotencyKey($idempotencyKey)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Idempotency-Key tidak valid.'
            );
        }

        if ($denied = $this->authorizeSaleInput($data, [], $userId)) {
            return $denied;
        }

        try {
            $updatedSaleId = $this->salesService->updateDraft(
                $saleId,
                $data,
                $userId,
                $idempotencyKey
            );

            $sale = $this->salesService->getSaleDetail(
                $updatedSaleId,
                $userId
            );

            if (!$sale) {
                $this->logError(
                    'update.detail',
                    new RuntimeException(
                        'Draft berhasil diperbarui tetapi detail tidak ditemukan.'
                    ),
                    ['sale_id' => $saleId]
                );

                return $this->apiFail(
                    ApiErrorCode::INTERNAL_SERVER_ERROR,
                    'Draft berhasil diperbarui tetapi detail gagal dimuat.'
                );
            }

            return $this->apiOk(
                $sale,
                'Draft penjualan berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'update',
                $e,
                'Terjadi kesalahan saat memperbarui draft.',
                ['sale_id' => $saleId]
            );
        }
    }


    // =========================================================
    // POST /api/v1/sales/sales-api/checkout
    // =========================================================
    public function checkout()
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        if (!is_array($data['payment'] ?? null)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Data pembayaran tidak valid.'
            );
        }

        $idempotencyKey = $this->getIdempotencyKey();

        if ($idempotencyKey === null) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Idempotency-Key wajib dikirim.'
            );
        }

        if (!$this->isValidIdempotencyKey($idempotencyKey)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Idempotency-Key tidak valid (maksimal 128 karakter: huruf, angka, titik, garis bawah, titik dua, tanda hubung).'
            );
        }

        try {
            $payment = $this->paymentFromRequest(
                $data['payment']
            );

            // Data pembayaran tidak ikut dikirim sebagai data penjualan
            // (menghindari hash ganda dan data pembayaran mentah di payload).
            $saleData = $data;
            unset($saleData['payment']);

            if ($denied = $this->authorizeSaleInput($saleData, $payment, $userId)) {
                return $denied;
            }

            $saleId = $this->salesService->checkout(
                $saleData,
                $payment,
                $userId,
                $idempotencyKey
            );

            $sale = $this->salesService->getSaleDetail(
                $saleId,
                $userId
            );

            if (!$sale) {
                $this->logError(
                    'checkout.detail',
                    new RuntimeException(
                        'Checkout berhasil tetapi detail tidak ditemukan.'
                    ),
                    ['sale_id' => $saleId]
                );

                return $this->apiFail(
                    ApiErrorCode::INTERNAL_SERVER_ERROR,
                    'Transaksi telah diproses tetapi detail gagal dimuat. Gunakan Idempotency-Key yang sama untuk mengulangi request.'
                );
            }

            return $this->apiOk(
                $sale,
                'Penjualan berhasil diselesaikan.',
                201
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'checkout',
                $e,
                'Terjadi kesalahan saat menyelesaikan penjualan.'
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api/reserve-number
    // =========================================================
    public function reserveNumber()
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        $reservationKey = trim(
            (string) ($data['reservation_key'] ?? '')
        );

        $manualNumber = isset($data['sale_number'])
            ? trim((string) $data['sale_number'])
            : null;

        if ($reservationKey === '') {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Reservation key wajib dikirim.'
            );
        }

        if (strlen($reservationKey) > 128) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Reservation key maksimal 128 karakter.'
            );
        }

        // String kosong diperlakukan sebagai tidak mengirim nomor manual.
        if ($manualNumber === '') {
            $manualNumber = null;
        }

        if (
            $manualNumber !== null
            && strlen($manualNumber) > self::MAX_MANUAL_NUMBER_LENGTH
        ) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Nomor transaksi maksimal '
                . self::MAX_MANUAL_NUMBER_LENGTH . ' karakter.'
            );
        }
        // disesuaikan nanti dengan DynamicRoute
        /* if (
            $manualNumber !== null
            && !(auth()->user()?->can('sales.manual_number') ?? false)
        ) {
            return $this->apiFail(
                ApiErrorCode::FORBIDDEN,
                'Anda tidak berhak menggunakan nomor transaksi manual.'
            );
        } */
        // disesuaikan nanti dengan DynamicRoute
        /* if (
            $manualNumber !== null
            && ! service('accessControl')->hasAllPermissions($userId, ['sales.api.sales-api.manual_number'])
        ) {
            return $this->apiFail(
                ApiErrorCode::FORBIDDEN,
                'Anda tidak berhak menggunakan nomor transaksi manual.'
            );
        } */
        try {
            $reservation = $this->salesService->reserveSaleNumber(
                $reservationKey,
                $userId,
                $manualNumber
            );

            return $this->apiOk(
                $reservation,
                'Nomor transaksi berhasil direservasi.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'reserveNumber',
                $e,
                'Terjadi kesalahan saat reservasi nomor transaksi.'
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api/{id}/post
    // =========================================================
    public function post($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        try {
            $paymentData = is_array($data['payment'] ?? null)
                ? $data['payment']
                : $data;

            $payment = $this->paymentFromRequest($paymentData);

            if ($denied = $this->authorizeSaleInput([], $payment, $userId)) {
                return $denied;
            }

            $idempotencyKey = $this->getIdempotencyKey();

            if ($idempotencyKey === null) {
                return $this->apiFail(
                    ApiErrorCode::BAD_REQUEST,
                    'Idempotency-Key wajib dikirim.'
                );
            }

            if (!$this->isValidIdempotencyKey($idempotencyKey)) {
                return $this->apiFail(
                    ApiErrorCode::BAD_REQUEST,
                    'Idempotency-Key tidak valid.'
                );
            }


            $this->salesService->postSale(
                $saleId,
                $payment,
                $userId,
                $idempotencyKey
            );

            $sale = $this->salesService->getSaleDetail(
                $saleId,
                $userId
            );

            if (!$sale) {
                $this->logError(
                    'post.detail',
                    new RuntimeException(
                        'Posting berhasil tetapi detail tidak ditemukan.'
                    ),
                    ['sale_id' => $saleId]
                );

                return $this->apiFail(
                    ApiErrorCode::INTERNAL_SERVER_ERROR,
                    'Penjualan berhasil diposting tetapi detail gagal dimuat.'
                );
            }

            return $this->apiOk(
                $sale,
                'Penjualan berhasil diposting.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'post',
                $e,
                'Terjadi kesalahan saat memposting penjualan.',
                ['sale_id' => $saleId]
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api/{id}/hold
    // =========================================================
    public function hold($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        try {
            $this->salesService->holdSale($saleId, $userId);

            return $this->saleResponse(
                'hold',
                $saleId,
                $userId,
                'Transaksi berhasil ditahan.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'hold',
                $e,
                'Terjadi kesalahan saat menahan transaksi.',
                ['sale_id' => $saleId]
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api/resume/{id}
    // =========================================================
    public function resume($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        try {
            $this->salesService->resumeSale($saleId, $userId);

            return $this->saleResponse(
                'resume',
                $saleId,
                $userId,
                'Transaksi berhasil dilanjutkan.'
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'resume',
                $e,
                'Terjadi kesalahan saat melanjutkan transaksi.',
                ['sale_id' => $saleId]
            );
        }
    }

    // =========================================================
    // POST /api/v1/sales/sales-api/{id}/cancel
    // =========================================================
    public function cancel($id = null)
    {
        $userId = $this->requireAuth();

        if ($userId < 1) {
            return $this->unauthenticatedResponse();
        }

        $saleId = $this->normalizeId($id);

        if ($saleId === null) {
            return $this->invalidIdResponse();
        }

        /*
         try {
            $this->salesService->cancelSale($saleId, $userId);

             return $this->saleResponse(
                 'cancel',
                 $saleId,
                 $userId,
                 'Transaksi berhasil dibatalkan.'
             );
         } catch (Throwable $e) {
             return $this->failFromException(
                 'cancel',
                 $e,
                 'Terjadi kesalahan saat membatalkan penjualan.',
                 ['sale_id' => $saleId]
             );
         } */

        $restoreHeld = filter_var(
            $this->request->getGet('restore_held') ?? '0',
            FILTER_VALIDATE_BOOLEAN
        );

        try {
            $this->salesService->cancelSale(
                $saleId,
                $userId,
                $restoreHeld
            );

            $message = $restoreHeld
                ? 'Transaksi dikembalikan ke daftar tertahan.'
                : 'Transaksi berhasil dibatalkan.';

            return $this->saleResponse(
                'cancel',
                $saleId,
                $userId,
                $message
            );
        } catch (Throwable $e) {
            return $this->failFromException(
                'cancel',
                $e,
                'Terjadi kesalahan saat membatalkan penjualan.',
                [
                    'sale_id'      => $saleId,
                    'restore_held' => $restoreHeld,
                ]
            );
        }
    }

    // =========================================================
    // HELPERS
    // =========================================================

    /**
     * Respons detail setelah perubahan status berhasil.
     * Perubahan sudah ter-commit; gagal memuat detail dilaporkan sebagai 500
     * dengan pesan yang jelas, bukan data kosong.
     */
    private function saleResponse(
        string $action,
        int $saleId,
        int $userId,
        string $message
    ) {
        $sale = $this->salesService->getSaleDetail($saleId, $userId);

        if (!$sale) {
            $this->logError(
                $action . '.detail',
                new RuntimeException(
                    'Perubahan status berhasil tetapi detail tidak ditemukan.'
                ),
                ['sale_id' => $saleId]
            );

            return $this->apiFail(
                ApiErrorCode::INTERNAL_SERVER_ERROR,
                'Perubahan berhasil diproses tetapi detail gagal dimuat.'
            );
        }

        return $this->apiOk($sale, $message);
    }

    /**
     * Pemetaan tunggal exception service menjadi respons API.
     *
     * Urutan penting: kelas turunan harus diperiksa sebelum induknya.
     * Exception di luar daftar (termasuk RuntimeException biasa dan error
     * database) adalah kegagalan sistem: dicatat di log, pesan generik ke klien.
     */
    private function failFromException(
        string $action,
        Throwable $e,
        string $fallbackMessage,
        array $context = []
    ) {
        // Exception domain modul Core (mis. organizationContext) dan
        // \DomainException ditangani handler terpusat ApiController.
        if ($e instanceof CoreDomainException || $e instanceof DomainException) {
            return $this->handleException($e, $fallbackMessage);
        }

        if ($e instanceof SaleNotFoundException) {
            return $this->apiFail(
                ApiErrorCode::NOT_FOUND,
                $e->getMessage()
            );
        }

        if ($e instanceof SaleAccessDeniedException) {
            return $this->apiFail(
                ApiErrorCode::FORBIDDEN,
                $e->getMessage()
            );
        }

        // InsufficientStockException turunan BusinessRuleException,
        // jadi harus diperiksa lebih dulu.
        if ($e instanceof InsufficientStockException) {
            return $this->apiFail(
                ApiErrorCode::CONFLICT,
                $e->getMessage(),
                extensions: ['code' => 'INSUFFICIENT_STOCK']
            );
        }

        if ($e instanceof ConflictException) {
            return $this->apiFail(
                ApiErrorCode::CONFLICT,
                $e->getMessage()
            );
        }

        if ($e instanceof BusinessRuleException) {
            return $this->apiFail(
                ApiErrorCode::DOMAIN_ERROR,
                $e->getMessage()
            );
        }

        if ($e instanceof InvalidArgumentException) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                $e->getMessage()
            );
        }

        $this->logError($action, $e, $context);

        return $this->apiFail(
            ApiErrorCode::INTERNAL_SERVER_ERROR,
            $fallbackMessage
        );
    }

    private function requireAuth(): int
    {
        return (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
    }

    private function unauthenticatedResponse()
    {
        return $this->apiFail(
            ApiErrorCode::UNAUTHENTICATED,
            'User tidak terautentikasi.'
        );
    }

    private function invalidIdResponse()
    {
        return $this->apiFail(
            ApiErrorCode::INVALID_ID,
            'ID penjualan tidak valid.'
        );
    }

    /**
     * Hanya menerima bilangan bulat positif.
     * Menolak desimal, notasi eksponen, nol, dan angka di luar batas integer.
     */
    private function normalizeId(mixed $id): ?int
    {
        return $this->validId(is_int($id) ? $id : (is_scalar($id) ? trim((string) $id) : null));
    }

    private function getIdempotencyKey(): ?string
    {
        $key = trim(
            $this->request->getHeaderLine('Idempotency-Key')
        );

        return $key === '' ? null : $key;
    }

    private function isValidIdempotencyKey(string $key): bool
    {
        return preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $key) === 1;
    }

    private function paymentFromRequest(array $data): array
    {
        $settlementMode = trim(
            (string) ($data['settlement_mode'] ?? '')
        );

        if (!in_array($settlementMode, self::SETTLEMENT_MODES, true)) {
            throw new InvalidArgumentException(
                'Mode pembayaran tidak valid.'
            );
        }

        $appliedAmount = $data['applied_amount']
            ?? $data['amount']
            ?? 0;

        $amountReceived = $data['amount_received']
            ?? $appliedAmount;

        // $changeAmount = $data['change_amount'] ?? 0;

        $paymentMethod = $data['payment_method'] ?? null;

        if ($paymentMethod !== null) {
            $paymentMethod = trim((string) $paymentMethod);

            if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
                throw new InvalidArgumentException(
                    'Metode pembayaran tidak valid.'
                );
            }
        }

        return [
            'settlement_mode'   => $settlementMode,
            'amount'            => $appliedAmount,
            'applied_amount'    => $appliedAmount,
            'amount_received'   => $amountReceived,
            // 'change_amount'     => $changeAmount,
            'payment_method'    => $paymentMethod,
            'reference_number'  => $this->nullableString(
                $data['reference_number'] ?? null
            ),
            'due_date'          => $this->nullableString(
                $data['due_date'] ?? null
            ),
            'payment_confirmed' => $this->normalizeBoolean(
                $data['payment_confirmed'] ?? false
            ),
            'buyer_name'        => $this->nullableString(
                $data['buyer_name'] ?? null
            ),
            'buyer_phone'       => $this->nullableString(
                $data['buyer_phone'] ?? null
            ),
            'collateral_note'   => $this->nullableString(
                $data['collateral_note'] ?? null
            ),
        ];
    }

    /**
     * Konversi boolean yang ketat.
     * String "false" tidak boleh berubah menjadi true.
     */
    private function normalizeBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }

        throw new InvalidArgumentException(
            'Nilai payment_confirmed harus berupa boolean.'
        );
    }

    /**
     * Izin yang bergantung pada isi request (registry hanya tahu endpoint).
     */
    private function authorizeSaleInput(array $saleData, array $payment, int $userId): ?ResponseInterface
    {
        $access = service('accessControl');

        if (
            ($payment['settlement_mode'] ?? 'paid') !== 'paid'
            && ! $access->hasPermission($userId, 'sales.credit')
        ) {
            return $this->apiFail(
                ApiErrorCode::FORBIDDEN,
                'Anda tidak berhak membuat transaksi tempo atau piutang.'
            );
        }

        $hasDiscount = (float) ($saleData['discount_amount'] ?? 0) > 0;

        foreach ((array) ($saleData['items'] ?? []) as $item) {
            if (is_array($item) && (float) ($item['discount_amount'] ?? 0) > 0) {
                $hasDiscount = true;
                break;
            }
        }

        if ($hasDiscount && ! $access->hasPermission($userId, 'sales.discount')) {
            return $this->apiFail(
                ApiErrorCode::FORBIDDEN,
                'Anda tidak berhak memberi diskon.'
            );
        }

        return null;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException(
                'Format nilai teks tidak valid.'
            );
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Satu request ID untuk controller dan service (log berkorelasi),
     * dikirim balik di header respons agar bisa dilaporkan klien.
     * Nilai dari klien hanya dipakai bila formatnya aman untuk log.
     */
    private function initRequestId(): void
    {
        $incoming = trim(
            $this->request->getHeaderLine('X-Request-Id')
        );

        $this->requestId = preg_match(
            '/^[A-Za-z0-9._:-]{8,64}$/D',
            $incoming
        ) === 1
            ? $incoming
            : bin2hex(random_bytes(8));

        $_SERVER['HTTP_X_REQUEST_ID'] = $this->requestId;

        $this->response->setHeader('X-Request-Id', $this->requestId);
    }

    private function logError(
        string $action,
        Throwable $e,
        array $context = []
    ): void {
        log_message('error', '[SalesApiController] {payload}', [
            'payload' => json_encode([
                'controller' => self::class,
                'action'     => $action,
                'request_id' => $this->requestId,
                'user_id'    => $this->requireAuth(),
                'context'    => $context,
                'message'    => $e->getMessage(),
                'class'      => get_class($e),
                'file'       => $e->getFile(),
                'line'       => $e->getLine(),
            ], JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
        ]);
    }

    public function exportCsv(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();

        try {
            $data = $this->getSalesExportData($userId);
            $columns = $this->salesExportColumns();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN PENJUALAN']);
            fputcsv($stream, ['Total Transaksi', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, array_column($columns, 'label'));
            foreach ($data['items'] as $item) {
                $row = [];
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
                    $row[] = $column['type'] === 'number' ? (float) $value : $this->salesExportSafeText($value);
                }
                fputcsv($stream, $row);
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->salesExportDownload('penjualan.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->salesExportError($e);
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        $bufferLevel = ob_get_level();
        $spreadsheet = null;
        try {
            $data = $this->getSalesExportData($userId);
            $columns = $this->salesExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Penjualan');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN PENJUALAN');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Transaksi: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));
            foreach ($columns as $index => $column) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '5', $column['label']);
            }
            $rowNumber = 6;
            foreach ($data['items'] as $item) {
                foreach ($columns as $index => $column) {
                    $cell = Coordinate::stringFromColumnIndex($index + 1) . $rowNumber;
                    $value = $item[$column['field']] ?? '';
                    if ($column['type'] === 'number') {
                        $sheet->setCellValue($cell, (float) $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                    }
                }
                $rowNumber++;
            }
            $sheet->getStyle("A1:{$lastColumn}5")->getFont()->setBold(true);
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:{$lastColumn}" . max(5, $rowNumber - 1));
            foreach (range(1, count($columns)) as $index) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
            }
            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();
            return $this->salesExportDownload('penjualan.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
            return $this->salesExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) $spreadsheet->disconnectWorksheets();
        }
    }

    public function exportPdf(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        try {
            $data = $this->getSalesExportData($userId);
            $columns = $this->salesExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}</style></head><body><h1>Laporan Penjualan</h1>';
            $html .= '<p>Total transaksi: ' . (int) $data['total'] . ' | Dicetak: ' . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';
            foreach ($columns as $column) $html .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($data['items'] as $item) {
                $html .= '<tr>';
                foreach ($columns as $column) {
                    $html .= '<td>' . htmlspecialchars((string) ($item[$column['field']] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($options);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            return $this->salesExportDownload('penjualan.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->salesExportError($e);
        }
    }

    private function getSalesExportData(int $userId): array
    {
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        if ($status !== '' && !in_array($status, ['draft', 'held', 'posted', 'cancelled'], true)) {
            throw new InvalidArgumentException('Filter status penjualan tidak valid.');
        }
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'status' => $status,
            'date_from' => trim((string) ($this->request->getGet('date_from') ?? '')),
            'date_to' => trim((string) ($this->request->getGet('date_to') ?? '')),
            'cashier_id' => $this->request->getGet('cashier_id'),
            'shift_id' => $this->request->getGet('shift_id'),
            'cashier_scope' => $this->request->getGet('cashier_scope'),
            'page' => 1,
            'per_page' => 100,
        ];
        $first = $this->salesService->getSales($filters, $userId);
        $total = (int) ($first['pagination']['total'] ?? 0);
        if ($total > 5000) {
            throw new InvalidArgumentException('Hasil ekspor melebihi batas 5.000 transaksi. Persempit filter terlebih dahulu.');
        }
        $items = $first['data'] ?? [];
        $pages = (int) ceil($total / 100);
        for ($page = 2; $page <= $pages; $page++) {
            $filters['page'] = $page;
            $result = $this->salesService->getSales($filters, $userId);
            $items = array_merge($items, $result['data'] ?? []);
        }
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah transaksi berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total];
    }

    private function salesExportColumns(): array
    {
        return [
            ['label' => 'Nomor Penjualan', 'field' => 'sale_number', 'type' => 'text'],
            ['label' => 'Tanggal', 'field' => 'sale_date', 'type' => 'text'],
            ['label' => 'Pelanggan', 'field' => 'customer_name', 'type' => 'text'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'text'],
            ['label' => 'Status Pembayaran', 'field' => 'payment_status', 'type' => 'text'],
            ['label' => 'Metode Pembayaran', 'field' => 'payment_method', 'type' => 'text'],
            ['label' => 'Penyelesaian', 'field' => 'settlement_mode', 'type' => 'text'],
            ['label' => 'Subtotal', 'field' => 'subtotal', 'type' => 'number'],
            ['label' => 'Diskon', 'field' => 'discount_amount', 'type' => 'number'],
            ['label' => 'Pajak', 'field' => 'tax_amount', 'type' => 'number'],
            ['label' => 'Total', 'field' => 'total_amount', 'type' => 'number'],
            ['label' => 'Dibayar', 'field' => 'paid_amount', 'type' => 'number'],
            ['label' => 'Uang Diterima', 'field' => 'amount_received', 'type' => 'number'],
            ['label' => 'Kembalian', 'field' => 'change_amount', 'type' => 'number'],
            ['label' => 'Jatuh Tempo', 'field' => 'due_date', 'type' => 'text'],
            ['label' => 'Catatan', 'field' => 'notes', 'type' => 'text'],
        ];
    }

    private function salesExportSafeText(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\\s]*[=+\\-@]/u', $text) ? "'" . $text : $text;
    }

    private function salesExportDownload(string $filename, string $content, string $mime): ResponseInterface
    {
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

    private function salesExportError(Throwable $e): ResponseInterface
    {
        if ($e instanceof InvalidArgumentException) {
            return $this->apiFail(ApiErrorCode::fromHttpStatus(422), $e->getMessage(), statusOverride: 422);
        }
        return $this->failFromException('export', $e, 'Gagal mengekspor laporan penjualan.');
    }

    public function cashierShift(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        try {
            $service = new \Modules\Sales\Services\CashierShiftService();
            $shift = $service->current($userId);
            return $this->apiOk(['shift' => $shift ? $service->get((int) $shift['id'], $userId) : null], 'Status shift kasir berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->failFromException('cashierShift', $e, 'Gagal memuat shift kasir.');
        }
    }

    public function openCashierShift(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        $data = $this->getRequestData();
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request tidak valid.');
        try {
            $shift = (new \Modules\Sales\Services\CashierShiftService())->open($data, $userId);
            return $this->apiOk(['shift' => $shift], 'Shift kasir berhasil dibuka.', 201);
        } catch (Throwable $e) {
            return $this->failFromException('openCashierShift', $e, 'Gagal membuka shift kasir.');
        }
    }

    public function closeCashierShift(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        $data = $this->getRequestData();
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request tidak valid.');
        try {
            $shift = (new \Modules\Sales\Services\CashierShiftService())->close($data, $userId);
            return $this->apiOk(['shift' => $shift], 'Shift kasir berhasil ditutup dan direkonsiliasi.');
        } catch (Throwable $e) {
            return $this->failFromException('closeCashierShift', $e, 'Gagal menutup shift kasir.');
        }
    }

    public function cashierShiftReport(): ResponseInterface
    {
        $userId = $this->requireAuth();
        if ($userId < 1) return $this->unauthenticatedResponse();
        try {
            $filters = [
                'date_from' => $this->request->getGet('date_from'),
                'date_to' => $this->request->getGet('date_to'),
            ];
            $result = (new \Modules\Sales\Services\CashierShiftService())->report($filters, $userId);
            return $this->apiOk($result, 'Laporan shift kasir berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->failFromException('cashierShiftReport', $e, 'Gagal memuat laporan shift kasir.');
        }
    }


}
