<?php

declare(strict_types=1);

namespace Modules\Procurement\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Procurement\Services\PurchaseInvoiceService;
use Throwable;

final class PurchaseInvoiceApiController extends ApiController
{
    private PurchaseInvoiceService $service;

    public function __construct()
    {
        $this->service = new PurchaseInvoiceService();
    }

    /** GET /purchase-invoice */
    public function index()
    {
        try {
            return $this->apiOk(
                $this->service->index([
                    'search' => $this->request->getGet('search'),
                    'status' => $this->request->getGet('status'),
                    'supplier_id' => $this->request->getGet('supplier_id'),
                    'page' => $this->request->getGet('page'),
                    'per_page' => $this->request->getGet('per_page'),
                ]),
                'Daftar invoice pembelian berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil daftar invoice pembelian.');
        }
    }

    /** POST /purchase-invoice */
    public function create()
    {
        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }
            $id = $this->service->create($data, $this->service->currentUserId());
            return $this->apiOk($this->service->show($id), 'Draft invoice pembelian berhasil dibuat.', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membuat invoice pembelian.');
        }
    }

    /** GET /purchase-invoice/available-receipts?supplier_id=123 */
    public function availableReceipts()
    {
        try {
            $supplierId = $this->request->getGet('supplier_id');
            $supplierId = $supplierId !== null && $supplierId !== '' ? (int) $supplierId : null;
            return $this->apiOk(
                $this->service->availableReceipts($supplierId),
                'Goods Receipt posted dengan sisa kuantitas invoice berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil Goods Receipt yang tersedia untuk invoice.');
        }
    }

    /** GET /purchase-invoice/{id} */
    public function show($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            return $this->apiOk($this->service->show($id), 'Detail invoice pembelian berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil detail invoice pembelian.');
        }
    }

    /** POST /purchase-invoice/{id}/verify */
    public function verify($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            $this->service->verify($id, $this->service->currentUserId());
            return $this->apiOk($this->service->show($id), 'Invoice pembelian berhasil diverifikasi.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memverifikasi invoice pembelian.');
        }
    }

    /** POST /purchase-invoice/{id}/post */
    public function post($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            $this->service->post($id, $this->service->currentUserId());
            return $this->apiOk($this->service->show($id), 'Invoice pembelian berhasil diposting.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memposting invoice pembelian.');
        }
    }

    /** POST /purchase-invoice/{id}/void */
    public function void($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }
            $this->service->void($id, $this->service->currentUserId(), (string) ($data['reason'] ?? ''));
            return $this->apiOk($this->service->show($id), 'Invoice pembelian berhasil di-void.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membatalkan invoice pembelian.');
        }
    }

    /** POST /purchase-invoice/{id}/allocate-payment */
    public function allocatePayment($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }
            $allocationId = $this->service->allocatePayment($id, $data, $this->service->currentUserId());
            return $this->apiOk(['id' => $allocationId, 'invoice' => $this->service->show($id)], 'Pembayaran berhasil dialokasikan ke invoice.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengalokasikan pembayaran supplier.');
        }
    }

    /** GET /purchase-invoice/available-payments?supplier_id=123 */
    public function availablePayments()
    {
        try {
            $supplierId = (int) $this->request->getGet('supplier_id');
            if ($supplierId < 1) {
                return $this->apiFail('supplier_id wajib diisi.', 400);
            }
            return $this->apiOk(
                $this->service->availablePayments($supplierId),
                'Pembayaran supplier dengan sisa alokasi berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil pembayaran supplier yang tersedia.');
        }
    }

    /** GET /purchase-invoice/supplier-payables/{supplierId} */
    public function supplierPayables($supplierId = null)
    {
        $supplierId = $this->validId($supplierId);
        if ($supplierId === null) {
            return $this->apiFail('ID supplier tidak valid.', 400);
        }
        try {
            return $this->apiOk($this->service->supplierPayables($supplierId), 'Posisi utang supplier berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil posisi utang supplier.');
        }
    }
}
