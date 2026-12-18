<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Pharmacy\Services\DashboardService;
use Modules\Pharmacy\Services\PharmacyReplenishmentService;
use Throwable;

class PharmacyApiController extends ApiController
{
    private DashboardService $dashboardService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->dashboardService = new DashboardService();
    }

    /**
     * GET /api/v1/pharmacy/dashboard
     */
    public function index(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getOverview($from, $to);

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/stock
     */
    public function stock()
    {
        try {
            $data = $this->dashboardService->getStockSummary();

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/procurement
     */
    public function procurement(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getProcurementSummary(
                $from,
                $to
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/distribution
     */
    public function distribution(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getDistributionSummary(
                $from,
                $to
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/finance
     */
    public function finance(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getFinanceSummary(
                $from,
                $to
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/outstanding
     */
    public function outstanding(): ResponseInterface
    {
        try {
            $data = $this->dashboardService->getOutstandingSummary();

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/returns
     */
    public function returns(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getReturnsSummary(
                $from,
                $to
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/expiring-batches?days=30
     */
    public function expiringBatches(): ResponseInterface
    {
        try {
            $days = (int) ($this->request->getGet('days') ?? 30);
            $days = max(1, min($days, 365));

            $data = $this->dashboardService->getExpiringBatches($days);

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/cash-flow
     */
    public function cashFlow(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $data = $this->dashboardService->getCashFlowChart(
                $from,
                $to
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }

    /**
     * GET /api/v1/pharmacy/dashboard/top-selling?limit=10
     */
    public function topSelling(): ResponseInterface
    {
        try {
            [$from, $to] = $this->getDateRange();

            $limit = (int) ($this->request->getGet('limit') ?? 10);
            $limit = max(1, min($limit, 100));

            $data = $this->dashboardService->getTopSellingProducts(
                $from,
                $to,
                $limit
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            return $this->handleError($e);
        }
    }
    /**
     * GET /api/v1/pharmacy/replenishment
     *
     * Replenishment recommendations are calculated from generic Inventory
     * balances and posted sale/delivery stock issues.
     */
    public function replenishment(): ResponseInterface
    {
        try {
            $data = (new PharmacyReplenishmentService())->getRecommendations(
                $this->request->getGet()
            );

            return $this->apiOk($data);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Replenishment] {message}', [
                'message' => $e->getMessage(),
            ]);

            return $this->apiFail(
                'Gagal menghitung rekomendasi pengadaan.',
                500
            );
        }
    }

    /**
     * POST /api/v1/pharmacy/replenishment-settings
     */
    public function saveReplenishmentSettings(): ResponseInterface
    {
        $data = $this->getJsonBody();
        if ($data instanceof ResponseInterface) {
            return $data;
        }

        $productId = (int) ($data['product_id'] ?? 0);

        try {
            $saved = (new PharmacyReplenishmentService())->saveProductSettings(
                $productId,
                $data
            );

            return $this->apiOk($saved, 'Pengaturan pengadaan produk berhasil disimpan.');
        } catch (\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Replenishment Settings] {message}', [
                'message' => $e->getMessage(),
            ]);

            return $this->apiFail('Gagal menyimpan pengaturan pengadaan produk.', 500);
        }
    }

    /**
     * GET /api/v1/pharmacy/pharmacy-api/operating-settings
     */
    public function operatingSettings(): ResponseInterface
    {
        try {
            return $this->apiOk(
                (new \\Modules\\Pharmacy\\Services\\PharmacyOperatingModeService())->getSettings()
            );
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Operating Settings] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal memuat pengaturan operasional farmasi.', 500);
        }
    }

    /**
     * POST /api/v1/pharmacy/pharmacy-api/save-operating-settings
     */
    public function saveOperatingSettings(): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (!is_array($payload)) {
            return $this->apiFail('Payload pengaturan operasional tidak valid.', 400);
        }

        try {
            $saved = (new \\Modules\\Pharmacy\\Services\\PharmacyOperatingModeService())->saveSettings($payload);
            return $this->apiOk($saved, 'Pengaturan operasional farmasi berhasil disimpan.');
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Operating Settings Save] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal menyimpan pengaturan operasional farmasi.', 500);
        }
    }

    /**
     * GET /api/v1/pharmacy/pharmacy-api/prescriptions
     */
    public function prescriptions(): ResponseInterface
    {
        try {
            $data = (new \\Modules\\Pharmacy\\Services\\PrescriptionService())->list($this->request->getGet());
            return $this->apiOk($data, 'Daftar resep berhasil dimuat.');
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Prescriptions] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal memuat daftar resep.', 500);
        }
    }

    /**
     * GET /api/v1/pharmacy/pharmacy-api/prescription/{id}
     */
    public function prescription($id = null): ResponseInterface
    {
        try {
            $data = (new \\Modules\\Pharmacy\\Services\\PrescriptionService())->detail((int) $id);
            return $this->apiOk($data, 'Detail resep berhasil dimuat.');
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 404);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Prescription Detail] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal memuat detail resep.', 500);
        }
    }

    /**
     * POST /api/v1/pharmacy/pharmacy-api/create-prescription
     */
    public function createPrescription(): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (!is_array($payload)) {
            return $this->apiFail('Payload resep tidak valid.', 400);
        }
        try {
            $data = (new \\Modules\\Pharmacy\\Services\\PrescriptionService())->create($payload);
            return $this->apiOk($data, 'Resep berhasil dibuat.', 201);
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Prescription Create] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal membuat resep.', 500);
        }
    }

    /**
     * POST /api/v1/pharmacy/pharmacy-api/review-prescription/{id}
     */
    public function reviewPrescription($id = null): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (!is_array($payload)) {
            return $this->apiFail('Payload pemeriksaan resep tidak valid.', 400);
        }
        try {
            $data = (new \\Modules\\Pharmacy\\Services\\PrescriptionService())->review((int) $id, $payload);
            return $this->apiOk($data, 'Hasil pemeriksaan resep berhasil disimpan.');
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Prescription Review] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal menyimpan pemeriksaan resep.', 500);
        }
    }

    /**
     * POST /api/v1/pharmacy/pharmacy-api/dispense-prescription/{id}
     * Attach a reviewed prescription to an already posted POS sale.
     */
    public function dispensePrescription($id = null): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        $saleId = (int) ($payload['sale_id'] ?? 0);
        if ($saleId < 1) {
            return $this->apiFail('Transaksi penjualan posted wajib dipilih.', 422);
        }
        try {
            $data = (new \\Modules\\Pharmacy\\Services\\PrescriptionService())->attachPostedSale((int) $id, $saleId);
            return $this->apiOk($data, 'Resep berhasil dikaitkan dengan transaksi penyerahan obat.');
        } catch (\\InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[Pharmacy Prescription Dispense] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal mengaitkan resep dengan transaksi.', 500);
        }
    }

    /**
     * Resolve reporting period from query parameters.
     *
     * Defaults to current month until today.
     *
     * @return array{0: string, 1: string}
     */
    private function getDateRange(): array
    {
        $from = $this->request->getGet('from')
            ?? date('Y-m-01');

        $to = $this->request->getGet('to')
            ?? date('Y-m-d');

        $fromDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $toDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);

        if (
            !$fromDate ||
            !$toDate ||
            $fromDate->format('Y-m-d') !== $from ||
            $toDate->format('Y-m-d') !== $to ||
            $from > $to
        ) {
            throw new \InvalidArgumentException(
                'Format periode tidak valid. Gunakan from dan to dengan format YYYY-MM-DD.'
            );
        }

        return [$from, $to];
    }

    private function handleError(Throwable $e): ResponseInterface
    {
        log_message('error', '[Pharmacy Dashboard] {message}', [
            'message' => $e->getMessage(),
        ]);

        if ($e instanceof \InvalidArgumentException) {
            return $this->apiFail(
                $e->getMessage(),
                422
            );
        }

        return $this->apiFail(
            'Gagal mengambil data dashboard.',
            500
        );
    }
}

/*

STANDAR REPONSE DARI ControllerApi
 protected function apiOk(
        $data = null,
        string $message = 'Success',
        int $code = 200
    ) {
        return $this->respond([
            'status'     => $code,
            'error'      => false,
            'message'    => $message,
            'data'       => $data,
            'csrf_token' => $this->getCsrfToken(),
        ], $code);
    }

    protected function apiFail(
        string|array $message = 'Error',
        int $code = 400,
        $errors = null
    ) {
        $response = [
            'status'     => $code,
            'error'      => true,
            'message'    => $message,
            'csrf_token' => $this->getCsrfToken(),
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return $this->respond($response, $code);
    }

    */
