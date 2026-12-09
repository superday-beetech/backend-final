<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use Modules\Master\Services\ProductCatalogService;
use Modules\Master\Services\ProductImageService;
use Modules\Master\Services\ProductUnitService;
use Throwable;
use InvalidArgumentException;
use RuntimeException;
use Dompdf\\Dompdf;
use Dompdf\\Options;
use PhpOffice\\PhpSpreadsheet\\Spreadsheet;
use PhpOffice\\PhpSpreadsheet\\Cell\\Coordinate;
use PhpOffice\\PhpSpreadsheet\\Cell\\DataType;
use PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx;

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

    /**
     * GET /product-api/products-csv
     * Ekspor seluruh katalog sesuai filter yang sama dengan index().
     */
    public function productsCsv()
    {
        try {
            $data = $this->getProductExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\\xEF\\xBB\\xBF");
            fputcsv($stream, ['LAPORAN MASTER PRODUK']);
            fputcsv($stream, ['Total Produk', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, array_column($this->productExportColumns(), 'label'));

            foreach ($data['items'] as $index => $item) {
                fputcsv($stream, $this->productExportRow($item, true, $index + 1));
            }

            rewind($stream);
            $csv = (string) stream_get_contents($stream);
            fclose($stream);

            return $this->productExportDownload(
                'master-produk.csv',
                $csv,
                'text/csv; charset=UTF-8'
            );
        } catch (Throwable $e) {
            return $this->productExportError($e);
        }
    }

    /**
     * GET /product-api/products-excel
     */
    public function productsExcel()
    {
        $spreadsheet = null;

        try {
            $data = $this->getProductExportData();
            $columns = $this->productExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Master Produk');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));

            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN MASTER PRODUK');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Produk: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));

            foreach ($columns as $index => $column) {
                $cell = Coordinate::stringFromColumnIndex($index + 1) . '5';
                $sheet->setCellValue($cell, $column['label']);
            }

            $rowNumber = 6;
            foreach ($data['items'] as $item) {
                $values = $this->productExportRow($item, false, $rowNumber - 5);
                foreach ($values as $index => $value) {
                    $cell = Coordinate::stringFromColumnIndex($index + 1) . $rowNumber;
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValue($cell, $value);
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
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))
                    ->setAutoSize(true);
            }

            $writer = new Xlsx($spreadsheet);
            $stream = fopen('php://temp', 'r+');
            $writer->save($stream);
            rewind($stream);
            $xlsx = (string) stream_get_contents($stream);
            fclose($stream);

            return $this->productExportDownload(
                'master-produk.xlsx',
                $xlsx,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        } catch (Throwable $e) {
            return $this->productExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    /**
     * GET /product-api/products-pdf
     */
    public function productsPdf()
    {
        try {
            $data = $this->getProductExportData();
            $headers = $this->productExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>
                body{font-family:DejaVu Sans,sans-serif;font-size:8px}
                h1{font-size:16px;margin:0 0 6px}p{margin:3px 0 12px}
                table{width:100%;border-collapse:collapse}
                th,td{border:1px solid #bbb;padding:4px;text-align:left}
                th{background:#eee} .num{text-align:right}
            </style></head><body>';
            $html .= '<h1>Laporan Master Produk</h1>';
            $html .= '<p>Total: ' . (int) $data['total'] . ' produk | Dicetak: '
                . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';

            foreach ($headers as $header) {
                $html .= '<th>' . htmlspecialchars($header['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            }
            $html .= '</tr></thead><tbody>';

            foreach ($data['items'] as $index => $item) {
                $html .= '<tr>';
                foreach ($this->productExportRow($item, false, $index + 1) as $value) {
                    $html .= '<td>' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</td>';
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

            return $this->productExportDownload(
                'master-produk.pdf',
                $pdf->output(),
                'application/pdf'
            );
        } catch (Throwable $e) {
            return $this->productExportError($e);
        }
    }

    private function getProductExportData(): array
    {
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'category_id' => (int) ($this->request->getGet('category_id') ?? 0),
            'is_active' => $this->request->getGet('is_active'),
        ];

        if (
            $filters['is_active'] !== null
            && $filters['is_active'] !== ''
            && !in_array((string) $filters['is_active'], ['0', '1'], true)
        ) {
            throw new InvalidArgumentException('Status produk tidak valid.');
        }

        $pageSize = 100;
        $first = $this->catalogService->list($filters, 1, $pageSize);
        $total = (int) ($first['total'] ?? 0);
        $maximum = 5000;

        if ($total > $maximum) {
            throw new InvalidArgumentException(
                'Hasil ekspor melebihi batas 5.000 produk. Persempit filter terlebih dahulu.'
            );
        }

        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / $pageSize);

        for ($page = 2; $page <= $pages; $page++) {
            $result = $this->catalogService->list($filters, $page, $pageSize);
            $items = array_merge($items, $result['items'] ?? []);
        }

        if (count($items) !== $total) {
            throw new RuntimeException(
                'Jumlah data katalog berubah saat ekspor. Silakan ulangi ekspor.'
            );
        }

        return ['items' => $items, 'total' => $total];
    }

    private function productExportColumns(): array
    {
        return [
            ['label' => 'No'],
            ['label' => 'Nama Produk'],
            ['label' => 'SKU'],
            ['label' => 'Barcode'],
            ['label' => 'Kategori'],
            ['label' => 'Satuan'],
            ['label' => 'Harga Beli'],
            ['label' => 'Harga Jual'],
            ['label' => 'Status'],
        ];
    }

    private function productExportRow(array $item, bool $neutralizeFormula = false, int $number = 0): array
    {
        $text = static function ($value) use ($neutralizeFormula): string {
            $value = (string) ($value ?? '');
            if ($neutralizeFormula && preg_match('/^[\\s]*[=+\\-@]/u', $value)) {
                return "'" . $value;
            }
            return $value;
        };

        return [
            $number,
            $text($item['name'] ?? ''),
            $text($item['sku'] ?? ''),
            $text($item['barcode'] ?? ''),
            $text($item['category_name'] ?? ''),
            $text($item['unit_abbreviation'] ?? $item['unit_name'] ?? ''),
            (float) ($item['purchase_price'] ?? 0),
            (float) ($item['selling_price'] ?? 0),
            (int) ($item['is_active'] ?? 0) === 1 ? 'Aktif' : 'Tidak Aktif',
        ];
    }

    private function productExportDownload(string $filename, string $content, string $mime)
    {
        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

    private function productExportError(Throwable $e)
    {
        if ($e instanceof InvalidArgumentException) {
            return $this->response->setStatusCode(422)->setJSON([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        log_message('error', 'Ekspor master produk gagal: {error}', [
            'error' => $e->getMessage(),
        ]);

        return $this->response->setStatusCode(500)->setJSON([
            'status' => 'error',
            'message' => 'Gagal mengekspor data produk.',
        ]);
    }

}
