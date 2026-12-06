<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use Modules\Master\Services\ProductCatalogService;
use Modules\Master\Services\ProductImageService;
use Modules\Master\Services\ProductUnitService;
use Throwable;

class ProductApiController extends ApiController
{
    private ProductCatalogService $catalogService;
    private ProductImageService $imageService;
    private ProductUnitService $unitService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->catalogService = new ProductCatalogService();
        $this->imageService = new ProductImageService();
        $this->unitService = new ProductUnitService();
    }

    /**
     * GET /products
     */
    public function index()
    {
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'category_id' => (int) ($this->request->getGet('category_id') ?? 0),
            'is_active' => $this->request->getGet('is_active'),
        ];

        if (
            $filters['is_active'] !== null &&
            $filters['is_active'] !== '' &&
            !in_array((string) $filters['is_active'], ['0', '1'], true)
        ) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Status produk tidak valid.'
            );
        }

        $page = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?? 10)));

        try {
            $result = $this->catalogService->list($filters, $page, $perPage);

            return $this->apiOk([
                'items' => $result['items'],
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'total_pages' => (int) ceil($result['total'] / $perPage),
                ],
            ], 'Data katalog berhasil diambil.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil katalog produk.');
        }
    }

    /**
     * GET /products/{id}
     */
    public function show($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        try {
            return $this->apiOk(
                $this->catalogService->detail($productId),
                'Detail produk berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil detail produk.');
        }
    }

    /**
     * POST /products
     */
    public function create()
    {
        $data = $this->getRequestData();

        if (!is_array($data)) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Format request tidak valid.'
            );
        }

        $rules = [
            'sku' => 'required|min_length[1]|max_length[50]',
            'name' => 'required|min_length[2]|max_length[180]',
            'category_id' => 'required|is_natural_no_zero',
            'unit_id' => 'required|is_natural_no_zero',
            'purchase_price' => 'permit_empty|numeric|greater_than_equal_to[0]',
            'selling_price' => 'permit_empty|numeric|greater_than_equal_to[0]',
            'barcode' => 'permit_empty|max_length[100]',
            'description' => 'permit_empty',
            'is_active' => 'permit_empty|in_list[0,1]',
        ];

        if (!$this->validateData($data, $rules)) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Validasi produk gagal.',
                null,
                ['errors' => $this->validator->getErrors()]
            );
        }

        try {
            return $this->apiOk(
                $this->catalogService->create($data, (int) auth()->id()),
                'Produk berhasil dibuat.',
                201
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membuat produk.');
        }
    }

    /**
     * PUT/PATCH /products/{id}
     */
    public function update($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        $data = $this->getRequestData();

        if (!is_array($data) || !$data) {
            return $this->apiFail(
                ApiErrorCode::EMPTY_PAYLOAD,
                'Data perubahan wajib diisi.'
            );
        }

        $rules = [
            'sku' => 'permit_empty|min_length[1]|max_length[50]',
            'name' => 'permit_empty|min_length[2]|max_length[180]',
            'category_id' => 'permit_empty|is_natural_no_zero',
            'unit_id' => 'permit_empty|is_natural_no_zero',
            'purchase_price' => 'permit_empty|numeric|greater_than_equal_to[0]',
            'selling_price' => 'permit_empty|numeric|greater_than_equal_to[0]',
            'barcode' => 'permit_empty|max_length[100]',
            'is_active' => 'permit_empty|in_list[0,1]',
        ];

        if (!$this->validateData($data, $rules)) {
            return $this->apiFail(
                ApiErrorCode::VALIDATION_ERROR,
                'Validasi perubahan produk gagal.',
                null,
                ['errors' => $this->validator->getErrors()]
            );
        }

        try {
            return $this->apiOk(
                $this->catalogService->update(
                    $productId,
                    $data,
                    (int) auth()->id()
                ),
                'Produk berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memperbarui produk.');
        }
    }

    /**
     * DELETE /products/{id}
     */
    public function delete($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        try {
            $this->catalogService->delete($productId);

            return $this->apiOk(
                ['id' => $productId],
                'Produk berhasil dihapus.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menghapus produk.');
        }
    }

    /**
     * GET /products/{id}/purchase-units
     */
    public function purchaseUnits($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        try {
            return $this->apiOk(
                $this->unitService->getProductUnits($productId),
                'Data satuan produk berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil satuan produk.');
        }
    }

    /**
     * GET /products/{id}/attributes
     */
    public function attributes($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        try {
            return $this->apiOk(
                $this->catalogService->attributes($productId),
                'Atribut produk berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil atribut produk.');
        }
    }

    /**
     * GET /products/{id}/prices
     */
    public function prices($id = null)
    {
        $productId = $this->validId($id);

        if (!$productId) {
            return $this->apiFail(
                ApiErrorCode::INVALID_ID,
                'ID produk tidak valid.'
            );
        }

        try {
            return $this->apiOk(
                $this->catalogService->prices($productId),
                'Harga produk berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil harga produk.');
        }
    }

    /**
     * POST /products/upload-image
     */
    public function uploadImage()
    {
        try {
            return $this->apiOk(
                $this->imageService->upload($this->request->getFile('image')),
                'Gambar berhasil diunggah.',
                201
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengunggah gambar.');
        }
    }

    /**
     * POST /products/delete-image
     */
    public function deleteImage()
    {
        try {
            $data = $this->request->getJSON(true);

            if (!is_array($data)) {
                return $this->apiFail(
                    ApiErrorCode::BAD_REQUEST,
                    'Format request tidak valid.'
                );
            }

            $this->imageService->delete((string) ($data['filename'] ?? ''));

            return $this->apiOk(null, 'Gambar sementara dihapus.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menghapus gambar.');
        }
    }

    /**
     * GET /Master/product-api/generateSku
     */
    public function generateSku()
    {
        $categoryId = (int) $this->request->getGet('category_id');
        $dosageForm = trim((string) $this->request->getGet('dosage_form'));

        if ($categoryId <= 0) {
            return $this->apiFail(
                ApiErrorCode::BAD_REQUEST,
                'Kategori produk wajib dipilih.'
            );
        }

        try {
            $sku = $this->catalogService->previewSku(
                $categoryId,
                $dosageForm
            );

            return $this->apiOk(
                ['sku' => $sku],
                'SKU berhasil dibuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membuat SKU.');
        }
    }
}
