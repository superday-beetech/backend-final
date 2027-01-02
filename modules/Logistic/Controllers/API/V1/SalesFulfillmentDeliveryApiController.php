<?php

declare(strict_types=1);

namespace Modules\Logistic\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Logistic\Services\SalesFulfillmentDeliveryService;
use Psr\Log\LoggerInterface;
use Throwable;

final class SalesFulfillmentDeliveryApiController extends ApiController
{
    private SalesFulfillmentDeliveryService $service;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->service = new SalesFulfillmentDeliveryService();
    }

    public function index()
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        try {
            return $this->apiOk($this->service->list([
                'page' => $this->request->getGet('page'),
                'per_page' => $this->request->getGet('per_page'),
                'status' => $this->request->getGet('status'),
            ]), 'Daftar pengiriman Sales Order berhasil dimuat.');
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment delivery index: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat daftar pengiriman.');
        }
    }

    public function createAction($id)
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        $fulfillmentId = filter_var($id, FILTER_VALIDATE_INT);
        if ($fulfillmentId === false || $fulfillmentId < 1) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID fulfillment tidak valid.');
        $data = $this->request->getJSON(true) ?? [];
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request tidak valid.');
        try {
            $id = $this->service->create((int) $fulfillmentId, $data);
            return $this->apiOk(['id' => $id], 'Dokumen Distribution/Delivery berhasil dibuat.', 201);
        } catch (\InvalidArgumentException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment delivery create: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal membuat dokumen pengiriman.');
        }
    }

    public function showAction($id)
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        $deliveryId = filter_var($id, FILTER_VALIDATE_INT);
        if ($deliveryId === false || $deliveryId < 1) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID pengiriman tidak valid.');
        try {
            return $this->apiOk($this->service->detail((int) $deliveryId), 'Detail Sales Delivery berhasil dimuat.');
        } catch (\\InvalidArgumentException | \\RuntimeException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment delivery detail: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat detail pengiriman.');
        }
    }

    public function shipAction($id)
    {
        return $this->changeStatus($id, 'ship');
    }

    public function deliverAction($id)
    {
        return $this->changeStatus($id, 'deliver');
    }

    public function cancelAction($id)
    {
        return $this->changeStatus($id, 'cancel');
    }

    private function changeStatus($id, string $action)
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        $deliveryId = filter_var($id, FILTER_VALIDATE_INT);
        if ($deliveryId === false || $deliveryId < 1) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID pengiriman tidak valid.');
        $data = $this->request->getJSON(true) ?? [];
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request tidak valid.');
        try {
            return $this->apiOk($this->service->updateStatus((int) $deliveryId, $action, $data), 'Status pengiriman berhasil diperbarui.');
        } catch (\InvalidArgumentException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment delivery action: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memperbarui dokumen pengiriman.');
        }
    }
}
