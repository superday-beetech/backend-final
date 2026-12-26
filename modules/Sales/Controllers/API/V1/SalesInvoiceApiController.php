<?php

declare(strict_types=1);

namespace Modules\Sales\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Sales\Services\SalesInvoiceService;
use Psr\Log\LoggerInterface;
use Throwable;

final class SalesInvoiceApiController extends ApiController
{
    private SalesInvoiceService $service;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->service = new SalesInvoiceService();
    }

    public function index()
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        try {
            return $this->apiOk($this->service->list([
                'page' => $this->request->getGet('page'),
                'per_page' => $this->request->getGet('per_page'),
                'search' => $this->request->getGet('search'),
                'status' => $this->request->getGet('status'),
            ]), 'Daftar Sales Invoice berhasil dimuat.');
        } catch (Throwable $e) {
            log_message('error', 'Sales invoice index: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat Sales Invoice.');
        }
    }

    public function show($id = null)
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        $id = filter_var($id, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID Sales Invoice tidak valid.');
        try {
            $invoice = $this->service->detail((int) $id);
            return $invoice
                ? $this->apiOk($invoice, 'Detail Sales Invoice berhasil dimuat.')
                : $this->apiFail(ApiErrorCode::NOT_FOUND, 'Sales Invoice tidak ditemukan.');
        } catch (Throwable $e) {
            log_message('error', 'Sales invoice show: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat detail Sales Invoice.');
        }
    }
}
