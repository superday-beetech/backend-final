<?php

declare(strict_types=1);

namespace Modules\Sales\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Sales\Services\SalesOrderService;
use Psr\Log\LoggerInterface;
use Throwable;

final class SalesOrderApiController extends ApiController
{
    private SalesOrderService $service;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->service = new SalesOrderService();
    }

    public function index()
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        try {
            return $this->apiOk($this->service->list([
                'page'=>$this->request->getGet('page'),
                'per_page'=>$this->request->getGet('per_page'),
                'search'=>$this->request->getGet('search'),
                'status'=>$this->request->getGet('status'),
            ]), 'Daftar Sales Order berhasil dimuat.');
        } catch (Throwable $e) {
            log_message('error', 'SalesOrder index: '.$e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat Sales Order.');
        }
    }

    public function show($id = null)
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        $id = filter_var($id, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID Sales Order tidak valid.');
        try {
            $order = $this->service->detail((int) $id);
            return $order
                ? $this->apiOk($order, 'Detail Sales Order berhasil dimuat.')
                : $this->apiFail(ApiErrorCode::NOT_FOUND, 'Sales Order tidak ditemukan.');
        } catch (Throwable $e) {
            log_message('error', 'SalesOrder show: '.$e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat detail Sales Order.');
        }
    }

    public function create()
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request tidak valid.');
        try {
            $id = $this->service->create($data);
            return $this->apiOk($this->service->detail($id), 'Sales Order berhasil dibuat.', 201);
        } catch (\InvalidArgumentException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'SalesOrder create: '.$e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal membuat Sales Order.');
        }
    }

    public function approveAction($id)
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        try {
            $this->service->approve((int) $id);
            return $this->apiOk($this->service->detail((int) $id), 'Sales Order disetujui dan stok berhasil direservasi.');
        } catch (Throwable $e) {
            log_message('error', 'SalesOrder approve: '.$e->getMessage());
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        }
    }

    public function rejectAction($id)
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        $data = $this->request->getJSON(true) ?? [];
        try {
            $this->service->reject((int) $id, (string) ($data['reason'] ?? ''));
            return $this->apiOk($this->service->detail((int) $id), 'Sales Order ditolak.');
        } catch (Throwable $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        }
    }

    public function cancelAction($id)
    {
        if ((int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0) < 1) return $this->unauthenticatedResponse();
        $data = $this->request->getJSON(true) ?? [];
        try {
            $this->service->cancel((int) $id, (string) ($data['reason'] ?? ''));
            return $this->apiOk($this->service->detail((int) $id), 'Sales Order dibatalkan dan reservasi aktif dilepas.');
        } catch (Throwable $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        }
    }
}
