<?php

declare(strict_types=1);

namespace Modules\Sales\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Sales\Services\SalesFulfillmentService;
use Psr\Log\LoggerInterface;
use Throwable;

final class SalesFulfillmentApiController extends ApiController
{
    private SalesFulfillmentService $service;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->service = new SalesFulfillmentService();
    }

    public function index()
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        try {
            return $this->apiOk($this->service->list([
                'page' => $this->request->getGet('page'),
                'per_page' => $this->request->getGet('per_page'),
                'sales_order_id' => $this->request->getGet('sales_order_id'),
            ]), 'Daftar fulfillment berhasil dimuat.');
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment index: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memuat fulfillment.');
        }
    }

    public function createAction($id)
    {
        if ($this->requireAuth() < 1) return $this->unauthenticatedResponse();
        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId < 1) {
            return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'ID Sales Order tidak valid.');
        }
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->apiFail(ApiErrorCode::BAD_REQUEST, 'Format request fulfillment tidak valid.');
        try {
            $result = $this->service->create((int) $orderId, $data);
            return $this->apiOk($result, 'Fulfillment dan Sales Invoice berhasil diposting.', 201);
        } catch (\InvalidArgumentException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (\\RuntimeException $e) {
            return $this->apiFail(ApiErrorCode::VALIDATION_ERROR, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Sales fulfillment create: ' . $e->getMessage());
            return $this->apiFail(ApiErrorCode::INTERNAL_SERVER_ERROR, 'Gagal memposting fulfillment.');
        }
    }
}
