<?php

declare(strict_types=1);

namespace Modules\Inventory\Controllers\API\V1;

use App\Core\ApiController;
use Config\Database;
use Modules\Core\Services\OrganizationContextService;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Modules\Inventory\Services\InventoryService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\ProductRecallService;
use RuntimeException;
use Throwable;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class InventoryApiController extends ApiController
{
    private InventoryService $inventoryService;
    private ProductRecallService $productRecallService;


    public function __construct()
    {
        $this->inventoryService = new InventoryService();
        $this->productRecallService = new ProductRecallService();

    }

    /**
     * Inventory locations scoped to the active organization and unit.
     */
    public function locations(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getInventoryLocations(
                $this->request->getGet()
            ),
            'Daftar lokasi inventory berhasil dimuat.'
        );
    }

    /**
     * Create an inventory location.
     */
    public function createLocation(): ResponseInterface
    {
        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        return $this->respondWithService(
            fn () => [
                'id' => $this->inventoryService->createInventoryLocation($data, $userId),
            ],
            'Lokasi inventory berhasil dibuat.'
        );
    }

    /**
     * Inventory transfers scoped to the active organization and unit.
     */
    public function transfers(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getInventoryTransfers(
                $this->request->getGet()
            ),
            'Daftar transfer inventory berhasil dimuat.'
        );
    }

    /**
     * Create a draft inventory transfer.
     */
    public function createTransfer(): ResponseInterface
    {
        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        return $this->respondWithService(
            fn () => [
                'id' => $this->inventoryService->createInventoryTransfer($data, $userId),
            ],
            'Draft transfer inventory berhasil dibuat.'
        );
    }

    /**
     * Post a draft inventory transfer.
     */
    public function postTransfer(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Transfer ID tidak valid.', 422);
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->postInventoryTransfer($id, $userId),
            'Transfer inventory berhasil diposting.'
        );
    }


    /**
     * Stock Overview
     */
    public function stockOverview(): ResponseInterface
    {
        $filters = $this->request->getGet();

        return $this->respondWithService(
            fn () => !empty($filters['valuation_detail'])
                ? $this->inventoryService->getStockValuation($filters)
                : $this->inventoryService->getStockOverview($filters),
            !empty($filters['valuation_detail'])
                ? 'Laporan valuasi persediaan berhasil dimuat.'
                : 'Stock overview berhasil dimuat.'
        );
    }

    /**
     * Product Batches
     */
    public function batches(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getBatches(
                $this->request->getGet()
            ),
            'Daftar batch berhasil dimuat.'
        );
    }

    public function batch(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Batch ID tidak valid.', 422);
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->getBatchDetail($id),
            'Detail batch berhasil dimuat.'
        );
    }

    /**
     * Stock Movements
     */
    public function movements(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getMovements(
                $this->request->getGet()
            ),
            'Riwayat pergerakan stok berhasil dimuat.'
        );
    }

    /**
     * FEFO Allocation
     */
    public function fefo(int $productId): ResponseInterface
    {
        $quantity = $this->request->getGet('quantity');

        if (
            $productId < 1 ||
            $quantity === null ||
            !is_numeric($quantity) ||
            !is_finite((float) $quantity) ||
            (float) $quantity <= 0
        ) {
            return $this->apiFail(
                'Product ID atau quantity tidak valid.',
                422
            );
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->getFefoAllocation(
                $productId,
                (float) $quantity
            ),
            'Alokasi stok FEFO berhasil diperoleh.'
        );
    }

    /**
     * Goods Receipt Posting
     */
    public function postGoodsReceipt(int $receiptId): ResponseInterface
    {
        if ($receiptId < 1) {
            return $this->apiFail(
                'Goods Receipt ID tidak valid.',
                422
            );
        }

        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        // Lot breakdown bersifat kondisional sesuai policy produk.
        // Receipt tanpa tracking lot harus tetap dapat diposting.
        $batchBreakdown = $data['batch_breakdown'] ?? [];
        if (!is_array($batchBreakdown)) {
            return $this->apiFail(
                'Format batch breakdown tidak valid.',
                422
            );
        }

        $serialBreakdown = $data['serial_breakdown'] ?? [];
        if (!is_array($serialBreakdown)) {
            return $this->apiFail(
                'Format serial breakdown tidak valid.',
                422
            );
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->postGoodsReceipt(
                $receiptId,
                $batchBreakdown,
                $userId,
                $serialBreakdown
            ),
            'Goods Receipt berhasil diposting.'
        );
    }

    /**
     * Stock Opname List
     */
    public function stockOpnames(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getOpnames(
                $this->request->getGet()
            ),
            'Daftar stock opname berhasil dimuat.'
        );
    }

    /**
     * Stock Opname Detail
     */
    public function opname(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Stock Opname ID tidak valid.',
                422
            );
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->getOpnameDetail($id),
            'Detail stock opname berhasil dimuat.'
        );
    }

    /**
     * Create Stock Opname
     */
    public function createStockOpname(): ResponseInterface
    {
        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithService(
            fn () => [
                'id' => $this->inventoryService->createStockOpname(
                    $data,
                    $userId
                ),
            ],
            'Stock opname berhasil dibuat.'
        );
    }

    /**
     * Save Stock Opname Counts
     */
    public function saveStockOpname(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Stock Opname ID tidak valid.',
                422
            );
        }

        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->saveStockOpnameCounts(
                $id,
                $data,
                $userId
            ),
            'Hasil penghitungan stock opname berhasil disimpan.'
        );
    }

    /**
     * Post Stock Opname
     */
    public function postStockOpname(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Stock Opname ID tidak valid.',
                422
            );
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithService(
            fn () => $this->inventoryService->postStockOpname(
                $id,
                $userId
            ),
            'Stock opname berhasil diposting.'
        );
    }

    public function policyConfiguration(): ResponseInterface
    {
        return $this->respondWithService(
            function (): array {
                $userId = $this->requireUserId();
                if ($userId < 1) {
                    throw new InvalidArgumentException('User tidak terautentikasi.');
                }

                $context = (new OrganizationContextService())->getCurrentContext($userId);
                $organizationId = (int) ($context['organization']['id'] ?? 0);
                $unitId = (int) ($context['unit']['id'] ?? 0);

                if ($organizationId < 1) {
                    throw new InvalidArgumentException('Konteks organisasi aktif wajib dipilih.');
                }

                $policy = new InventoryPolicyService(Database::connect('apps'));

                return $policy->getConfiguration(
                    $organizationId,
                    $unitId > 0 ? $unitId : null
                );
            },
            'Konfigurasi kebijakan inventory berhasil dimuat.'
        );
    }

    public function productPolicy(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Product ID inventory tidak valid.', 422);
        }
        return $this->respondWithService(
            fn () => $this->inventoryService->getProductPolicy($id),
            'Kebijakan inventory produk berhasil dimuat.'
        );
    }

    /**
     * Generic stock adjustment documents.
     */
    public function adjustments(): ResponseInterface
    {
        return $this->respondWithService(
            fn () => $this->inventoryService->getAdjustments($this->request->getGet()),
            'Daftar stock adjustment berhasil dimuat.'
        );
    }

    public function adjustment(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Stock adjustment ID tidak valid.', 422);
        }
        return $this->respondWithService(
            fn () => $this->inventoryService->getAdjustmentDetail($id),
            'Detail stock adjustment berhasil dimuat.'
        );
    }

    public function createAdjustment(): ResponseInterface
    {
        $data = $this->getJsonBody();
        if ($data instanceof ResponseInterface) {
            return $data;
        }
        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }
        return $this->respondWithService(
            fn () => ['id' => $this->inventoryService->createAdjustment($data, $userId)],
            'Draft stock adjustment berhasil dibuat.'
        );
    }

    public function cancelAdjustment(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Stock adjustment ID tidak valid.', 422);
        }
        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }
        return $this->respondWithService(
            fn () => $this->inventoryService->cancelAdjustment($id, $userId),
            'Draft stock adjustment berhasil dibatalkan.'
        );
    }

    public function postAdjustment(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail('Stock adjustment ID tidak valid.', 422);
        }
        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }
        return $this->respondWithService(
            fn () => $this->inventoryService->postAdjustment($id, $userId),
            'Stock adjustment berhasil diposting.'
        );
    }

    /**
 * Product Recall List
 */
    public function productRecalls(): ResponseInterface
    {
        $filters = $this->request->getGet();

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));

        unset($filters['page'], $filters['per_page']);

        return $this->respondWithRecallService(
            fn () => $this->productRecallService->getProductRecalls(
                $filters,
                $page,
                $perPage
            ),
            'Daftar product recall berhasil dimuat.'
        );
    }

    /**
     * Product Recall Detail
     */
    public function productRecall(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Product Recall ID tidak valid.',
                422
            );
        }

        return $this->respondWithRecallService(
            fn () => $this->productRecallService->getProductRecallDetail($id),
            'Detail product recall berhasil dimuat.'
        );
    }

    /**
     * Create Product Recall
     */
    public function createProductRecall(): ResponseInterface
    {
        $data = $this->getJsonBody();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithRecallService(
            fn () => [
                'id' => $this->productRecallService->createProductRecall(
                    $data,
                    $userId
                ),
            ],
            'Product recall berhasil dibuat.'
        );
    }

    /**
     * Apply Product Recall
     */
    public function applyProductRecall(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Product Recall ID tidak valid.',
                422
            );
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithRecallService(
            fn () => $this->productRecallService->applyProductRecall(
                $id,
                $userId
            ),
            'Product recall berhasil diterapkan.'
        );
    }

    /**
     * Close Product Recall
     */
    public function closeProductRecall(int $id): ResponseInterface
    {
        if ($id < 1) {
            return $this->apiFail(
                'Product Recall ID tidak valid.',
                422
            );
        }

        try {
            $userId = $this->requireUserId();
        } catch (Throwable $e) {
            return $this->handleException($e);
        }

        if ($userId < 1) {
            return $this->apiFail(
                'User tidak terautentikasi.',
                401
            );
        }

        return $this->respondWithRecallService(
            fn () => $this->productRecallService->closeProductRecall(
                $id,
                $userId
            ),
            'Product recall berhasil ditutup.'
        );
    }

    /**
     * Read JSON request body.
     */
    private function getJsonBody(): array|ResponseInterface
    {
        $data = $this->request->getJSON(true);

        if (!is_array($data)) {
            return $this->apiFail(
                'Request body harus berupa JSON object.',
                400
            );
        }

        return $data;
    }

    /**
 * Standard product recall response handler.
 */
    private function respondWithRecallService(
        callable $callback,
        string $message
    ): ResponseInterface {
        try {
            return $this->apiOk(
                $callback(),
                $message
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            return $this->apiFail(
                $e->getMessage(),
                422
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[InventoryApiController:ProductRecall] {message}',
                ['message' => $e->getMessage()]
            );

            return $this->apiFail(
                'Terjadi kesalahan saat memproses product recall.',
                500
            );
        }
    }
    /**
     * Standard service response handler.
     */
    private function respondWithService(
        callable $callback,
        string $message
    ): ResponseInterface {
        try {
            return $this->apiOk(
                $callback(),
                $message
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            return $this->apiFail(
                $e->getMessage(),
                422
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[InventoryApiController] {message}',
                ['message' => $e->getMessage()]
            );

            return $this->apiFail(
                'Terjadi kesalahan saat memproses inventory.',
                500
            );
        }
    }

    /**
     * Ekspor seluruh riwayat mutasi sesuai filter yang sama dengan movements().
     */



    public function stockOpnamesCsv(): ResponseInterface
    {
        try {
            $data = $this->getOpnameExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN STOCK OPNAME']);
            fputcsv($stream, ['Total Opname', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, ['No', 'Nomor Opname', 'Tanggal', 'Status', 'Catatan']);
            foreach ($data['items'] as $index => $item) {
                fputcsv($stream, [
                    $index + 1,
                    $this->exportSafeText($item['opname_number'] ?? ''),
                    (string) ($item['opname_date'] ?? ''),
                    $this->exportSafeText($item['status'] ?? ''),
                    $this->exportSafeText($item['notes'] ?? ''),
                ]);
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->movementExportDownload('stock-opname.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    public function stockOpnamesExcel(): ResponseInterface
    {
        $spreadsheet = null;
        try {
            $data = $this->getOpnameExportData();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Stock Opname');
            $headers = ['No', 'Nomor Opname', 'Tanggal', 'Status', 'Catatan'];
            $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN STOCK OPNAME');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Opname: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));
            $sheet->mergeCells("A4:{$lastColumn}4");
            $sheet->setCellValue('A4', 'Nilai sesuai kebijakan produk: ' . number_format((float) ($data['summary']['stock_value'] ?? 0), 2, ',', '.'));
            $sheet->mergeCells("A5:{$lastColumn}5");
            $sheet->setCellValue('A5', 'Simulasi seluruh produk FIFO: ' . number_format((float) ($data['summary']['fifo_stock_value'] ?? 0), 2, ',', '.'));
            $sheet->mergeCells("A6:{$lastColumn}6");
            $sheet->setCellValue('A6', 'Simulasi seluruh produk Average: ' . number_format((float) ($data['summary']['weighted_average_stock_value'] ?? 0), 2, ',', '.'));
            $sheet->mergeCells("A4:{$lastColumn}4");
            $sheet->setCellValue('A4', 'Total Nilai Persediaan: ' . number_format((float) ($data['summary']['stock_value'] ?? 0), 2, ',', '.'));
            foreach ($headers as $index => $header) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '8', $header);
            }
            $row = 9;
            foreach ($data['items'] as $index => $item) {
                $values = [
                    $index + 1,
                    (string) ($item['opname_number'] ?? ''),
                    (string) ($item['opname_date'] ?? ''),
                    (string) ($item['status'] ?? ''),
                    (string) ($item['notes'] ?? ''),
                ];
                foreach ($values as $columnIndex => $value) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex + 1) . $row;
                    if (is_int($value)) {
                        $sheet->setCellValue($cell, $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                    }
                }
                $row++;
            }
            $sheet->getStyle("A1:{$lastColumn}8")->getFont()->setBold(true);
            $sheet->freezePane('A9');
            $sheet->setAutoFilter("A8:{$lastColumn}" . max(8, $row - 1));
            foreach (range(1, count($headers)) as $columnIndex) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
            }
            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();
            return $this->movementExportDownload('stock-opname.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function stockOpnamesPdf(): ResponseInterface
    {
        try {
            $data = $this->getOpnameExportData();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>
                body{font-family:DejaVu Sans,sans-serif;font-size:9px}
                table{width:100%;border-collapse:collapse}
                th,td{border:1px solid #bbb;padding:5px;text-align:left}th{background:#eee}
            </style></head><body><h1>Laporan Stock Opname</h1>';
            $html .= '<p>Total opname: ' . (int) $data['total'] . ' | Dicetak: '
                . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p>';
            $html .= '<table><thead><tr><th>No</th><th>Nomor Opname</th><th>Tanggal</th><th>Status</th><th>Catatan</th></tr></thead><tbody>';
            foreach ($data['items'] as $index => $item) {
                $html .= '<tr><td>' . ($index + 1) . '</td>';
                foreach (['opname_number', 'opname_date', 'status', 'notes'] as $field) {
                    $html .= '<td>' . htmlspecialchars((string) ($item[$field] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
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
            return $this->movementExportDownload('stock-opname.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    private function getOpnameExportData(): array
    {
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'status' => trim((string) ($this->request->getGet('status') ?? '')),
        ];
        $pageSize = 100;
        $first = $this->inventoryService->getOpnames(array_merge($filters, [
            'page' => 1,
            'per_page' => $pageSize,
        ]));
        $total = (int) ($first['pagination']['total'] ?? 0);
        if ($total > 5000) {
            throw new InvalidArgumentException(
                'Hasil ekspor melebihi batas 5.000 opname. Persempit filter terlebih dahulu.'
            );
        }
        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / $pageSize);
        for ($page = 2; $page <= $pages; $page++) {
            $result = $this->inventoryService->getOpnames(array_merge($filters, [
                'page' => $page,
                'per_page' => $pageSize,
            ]));
            $items = array_merge($items, $result['items'] ?? []);
        }
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah opname berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total, 'summary' => $first['summary'] ?? []];
    }

    public function batchesCsv(): ResponseInterface
    {
        try {
            $data = $this->getBatchExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN PRODUCT BATCH']);
            fputcsv($stream, ['Total Batch', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, ['No', 'SKU', 'Produk', 'Nomor Batch', 'Kedaluwarsa', 'Diterima', 'Sisa Stok', 'Biaya / Unit', 'Status']);

            foreach ($data['items'] as $index => $item) {
                fputcsv($stream, [
                    $index + 1,
                    $this->exportSafeText($item['sku'] ?? ''),
                    $this->exportSafeText($item['product_name'] ?? ''),
                    $this->exportSafeText($item['batch_number'] ?? ''),
                    (string) ($item['expired_at'] ?? ''),
                    (float) ($item['received_quantity'] ?? 0),
                    (float) ($item['quantity_remaining'] ?? 0),
                    (float) ($item['unit_cost'] ?? 0),
                    $this->exportSafeText($item['status'] ?? ''),
                ]);
            }

            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->movementExportDownload('product-batch.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    public function batchesExcel(): ResponseInterface
    {
        $spreadsheet = null;
        try {
            $data = $this->getBatchExportData();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Product Batch');
            $headers = ['No', 'SKU', 'Produk', 'Nomor Batch', 'Kedaluwarsa', 'Diterima', 'Sisa Stok', 'Biaya / Unit', 'Status'];
            $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN PRODUCT BATCH');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Batch: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));
            foreach ($headers as $index => $header) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '6', $header);
            }

            $row = 7;
            foreach ($data['items'] as $index => $item) {
                $values = [
                    $index + 1,
                    (string) ($item['sku'] ?? ''),
                    (string) ($item['product_name'] ?? ''),
                    (string) ($item['batch_number'] ?? ''),
                    (string) ($item['expired_at'] ?? ''),
                    (float) ($item['received_quantity'] ?? 0),
                    (float) ($item['quantity_remaining'] ?? 0),
                    (float) ($item['unit_cost'] ?? 0),
                    (string) ($item['status'] ?? ''),
                ];
                foreach ($values as $columnIndex => $value) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex + 1) . $row;
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValue($cell, $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                    }
                }
                $row++;
            }

            $sheet->getStyle("A1:{$lastColumn}8")->getFont()->setBold(true);
            $sheet->freezePane('A9');
            $sheet->setAutoFilter("A8:{$lastColumn}" . max(8, $row - 1));
            foreach (range(1, count($headers)) as $columnIndex) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
            }

            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();
            return $this->movementExportDownload('product-batch.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function batchesPdf(): ResponseInterface
    {
        try {
            $data = $this->getBatchExportData();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>
                body{font-family:DejaVu Sans,sans-serif;font-size:8px}
                table{width:100%;border-collapse:collapse}
                th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}
            </style></head><body><h1>Laporan Product Batch</h1>';
            $html .= '<p>Total batch: ' . (int) $data['total'] . ' | Dicetak: '
                . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p>';
            $html .= '<table><thead><tr><th>No</th><th>SKU</th><th>Produk</th><th>Nomor Batch</th><th>Kedaluwarsa</th><th>Diterima</th><th>Sisa Stok</th><th>Biaya / Unit</th><th>Status</th></tr></thead><tbody>';
            foreach ($data['items'] as $index => $item) {
                $html .= '<tr><td>' . ($index + 1) . '</td>';
                foreach (['sku', 'product_name', 'batch_number', 'expired_at'] as $field) {
                    $html .= '<td>' . htmlspecialchars((string) ($item[$field] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '<td>' . (float) ($item['received_quantity'] ?? 0) . '</td>';
                $html .= '<td>' . (float) ($item['quantity_remaining'] ?? 0) . '</td>';
                $html .= '<td>' . (float) ($item['unit_cost'] ?? 0) . '</td>';
                $html .= '<td>' . htmlspecialchars((string) ($item['status'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $html .= '</tbody></table></body></html>';
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($options);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            return $this->movementExportDownload('product-batch.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    private function getBatchExportData(): array
    {
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'status' => trim((string) ($this->request->getGet('status') ?? '')),
        ];
        $pageSize = 100;
        $first = $this->inventoryService->getBatches(array_merge($filters, [
            'page' => 1,
            'per_page' => $pageSize,
        ]));
        $total = (int) ($first['pagination']['total'] ?? 0);
        if ($total > 5000) {
            throw new InvalidArgumentException(
                'Hasil ekspor melebihi batas 5.000 batch. Persempit filter terlebih dahulu.'
            );
        }
        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / $pageSize);
        for ($page = 2; $page <= $pages; $page++) {
            $result = $this->inventoryService->getBatches(array_merge($filters, [
                'page' => $page,
                'per_page' => $pageSize,
            ]));
            $items = array_merge($items, $result['items'] ?? []);
        }
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah batch berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total, 'summary' => $first['summary'] ?? []];
    }

    public function stockOverviewCsv(): ResponseInterface
    {
        try {
            $data = $this->getStockOverviewExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN RINGKASAN STOK']);
            fputcsv($stream, ['Total Produk', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, ['Nilai sesuai kebijakan produk', (float) ($data['summary']['stock_value'] ?? 0)]);
            fputcsv($stream, ['Simulasi seluruh produk FIFO', (float) ($data['summary']['fifo_stock_value'] ?? 0)]);
            fputcsv($stream, ['Simulasi seluruh produk Average', (float) ($data['summary']['weighted_average_stock_value'] ?? 0)]);
            fputcsv($stream, []);
            fputcsv($stream, ['No', 'SKU', 'Barcode', 'Produk', 'Satuan', 'Stok Tersedia', 'Stok Kedaluwarsa', 'Jumlah Batch', 'Nilai Persediaan', 'Metode Biaya']);

            foreach ($data['items'] as $index => $item) {
                fputcsv($stream, [
                    $index + 1,
                    $this->exportSafeText($item['sku'] ?? ''),
                    $this->exportSafeText($item['barcode'] ?? ''),
                    $this->exportSafeText($item['product_name'] ?? ''),
                    $this->exportSafeText($item['unit'] ?? ''),
                    (float) ($item['available_stock'] ?? 0),
                    (float) ($item['expired_stock'] ?? 0),
                    (int) ($item['batch_count'] ?? 0),
                    (float) ($item['stock_value'] ?? 0),
                    (string) (($item['costing_method'] ?? 'fifo') === 'weighted_average' ? 'Average' : 'FIFO'),
                ]);
            }

            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);

            return $this->movementExportDownload('ringkasan-stok.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    public function stockOverviewExcel(): ResponseInterface
    {
        $spreadsheet = null;

        try {
            $data = $this->getStockOverviewExportData();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Ringkasan Stok');
            $headers = ['No', 'SKU', 'Barcode', 'Produk', 'Stok Tersedia', 'Stok Kedaluwarsa', 'Jumlah Batch', 'Nilai Persediaan', 'Metode Biaya'];
            $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN RINGKASAN STOK');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Produk: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));
            $sheet->mergeCells("A4:{$lastColumn}4");
            $sheet->setCellValue('A4', 'Nilai sesuai kebijakan produk: ' . number_format((float) ($data['summary']['stock_value'] ?? 0), 2, ',', '.'));
            $sheet->mergeCells("A5:{$lastColumn}5");
            $sheet->setCellValue('A5', 'Simulasi seluruh produk FIFO: ' . number_format((float) ($data['summary']['fifo_stock_value'] ?? 0), 2, ',', '.'));
            $sheet->mergeCells("A6:{$lastColumn}6");
            $sheet->setCellValue('A6', 'Simulasi seluruh produk Average: ' . number_format((float) ($data['summary']['weighted_average_stock_value'] ?? 0), 2, ',', '.'));

            foreach ($headers as $index => $header) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '8', $header);
            }

            $row = 9;
            foreach ($data['items'] as $index => $item) {
                $values = [
                    $index + 1,
                    (string) ($item['sku'] ?? ''),
                    (string) ($item['barcode'] ?? ''),
                    (string) ($item['product_name'] ?? ''),
                    (string) ($item['unit'] ?? ''),
                    (float) ($item['available_stock'] ?? 0),
                    (float) ($item['expired_stock'] ?? 0),
                    (int) ($item['batch_count'] ?? 0),
                    (float) ($item['stock_value'] ?? 0),
                    (string) (($item['costing_method'] ?? 'fifo') === 'weighted_average' ? 'Average' : 'FIFO'),
                ];
                foreach ($values as $columnIndex => $value) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex + 1) . $row;
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValue($cell, $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                    }
                }
                $row++;
            }

            $sheet->getStyle("A1:{$lastColumn}6")->getFont()->setBold(true);
            $sheet->freezePane('A7');
            $sheet->setAutoFilter("A6:{$lastColumn}" . max(6, $row - 1));
            foreach (range(1, count($headers)) as $columnIndex) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
            }

            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();

            return $this->movementExportDownload(
                'ringkasan-stok.xlsx',
                $content,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function stockOverviewPdf(): ResponseInterface
    {
        try {
            $data = $this->getStockOverviewExportData();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>
                body{font-family:DejaVu Sans,sans-serif;font-size:9px}
                table{width:100%;border-collapse:collapse}
                th,td{border:1px solid #bbb;padding:5px;text-align:left}
                th{background:#eee}
            </style></head><body><h1>Laporan Ringkasan Stok</h1>';
            $html .= '<p>Total produk: ' . (int) $data['total'] . ' | Total nilai persediaan: ' . number_format((float) ($data['summary']['stock_value'] ?? 0), 2, ',', '.') . ' | FIFO: ' . number_format((float) ($data['summary']['fifo_stock_value'] ?? 0), 2, ',', '.') . ' | Average: ' . number_format((float) ($data['summary']['weighted_average_stock_value'] ?? 0), 2, ',', '.') . ' | Dicetak: '
                . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p>';
            $html .= '<table><thead><tr><th>No</th><th>SKU</th><th>Barcode</th><th>Produk</th><th>Satuan</th><th>Stok Tersedia</th><th>Stok Kedaluwarsa</th><th>Jumlah Batch</th><th>Nilai Persediaan</th><th>Metode Biaya</th></tr></thead><tbody>';

            foreach ($data['items'] as $index => $item) {
                $html .= '<tr><td>' . ($index + 1) . '</td>';
                foreach (['sku', 'barcode', 'product_name', 'unit'] as $field) {
                    $html .= '<td>' . htmlspecialchars((string) ($item[$field] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '<td>' . (float) ($item['available_stock'] ?? 0) . '</td>';
                $html .= '<td>' . (float) ($item['expired_stock'] ?? 0) . '</td>';
                $html .= '<td>' . (int) ($item['batch_count'] ?? 0) . '</td>';
                $html .= '<td>' . number_format((float) ($item['stock_value'] ?? 0), 2, ',', '.') . '</td>';
                $html .= '<td>' . htmlspecialchars((string) (($item['costing_method'] ?? 'fifo') === 'weighted_average' ? 'Average' : 'FIFO'), ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $html .= '</tbody></table></body></html>';

            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($options);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();

            return $this->movementExportDownload('ringkasan-stok.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    private function getStockOverviewExportData(): array
    {
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'location_id' => $this->request->getGet('location_id') !== null && $this->request->getGet('location_id') !== ''
                ? (int) $this->request->getGet('location_id')
                : null,
        ];
        $pageSize = 100;
        $first = $this->inventoryService->getStockOverview(array_merge($filters, [
            'page' => 1,
            'per_page' => $pageSize,
        ]));
        $total = (int) ($first['pagination']['total'] ?? 0);

        if ($total > 5000) {
            throw new InvalidArgumentException(
                'Hasil ekspor melebihi batas 5.000 produk. Persempit pencarian terlebih dahulu.'
            );
        }

        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / $pageSize);
        for ($page = 2; $page <= $pages; $page++) {
            $result = $this->inventoryService->getStockOverview(array_merge($filters, [
                'page' => $page,
                'per_page' => $pageSize,
                'include_summary' => false,
            ]));
            $items = array_merge($items, $result['items'] ?? []);
        }

        if (count($items) !== $total) {
            throw new RuntimeException(
                'Jumlah produk berubah saat ekspor. Silakan ulangi ekspor.'
            );
        }

        return ['items' => $items, 'total' => $total, 'summary' => $first['summary'] ?? []];
    }

    private function exportSafeText($value): string
    {
        $value = (string) ($value ?? '');
        return preg_match('/^[\s]*[=+\-@]/u', $value) ? "'" . $value : $value;
    }

    public function movementsCsv(): ResponseInterface
    {
        try {
            $data = $this->getMovementExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN PERGERAKAN STOK']);
            fputcsv($stream, ['Total Mutasi', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, array_column($this->movementExportColumns(), 'label'));

            foreach ($data['items'] as $index => $item) {
                fputcsv($stream, $this->movementExportRow($item, $index + 1, true));
            }

            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);

            return $this->movementExportDownload(
                'mutasi-stok.csv',
                $content,
                'text/csv; charset=UTF-8'
            );
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    public function movementsExcel(): ResponseInterface
    {
        $spreadsheet = null;

        try {
            $data = $this->getMovementExportData();
            $columns = $this->movementExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Mutasi Stok');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));

            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN PERGERAKAN STOK');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Mutasi: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));

            foreach ($columns as $index => $column) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '5', $column['label']);
            }

            $row = 6;
            foreach ($data['items'] as $index => $item) {
                foreach ($this->movementExportRow($item, $index + 1) as $columnIndex => $value) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex + 1) . $row;
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValue($cell, $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                    }
                }
                $row++;
            }

            $sheet->getStyle("A1:{$lastColumn}5")->getFont()->setBold(true);
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:{$lastColumn}" . max(5, $row - 1));
            foreach (range(1, count($columns)) as $columnIndex) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
            }

            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();

            return $this->movementExportDownload(
                'mutasi-stok.xlsx',
                $content,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function movementsPdf(): ResponseInterface
    {
        try {
            $data = $this->getMovementExportData();
            $columns = $this->movementExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>
                body{font-family:DejaVu Sans,sans-serif;font-size:7px}
                h1{font-size:15px}table{width:100%;border-collapse:collapse}
                th,td{border:1px solid #bbb;padding:3px;text-align:left}
                th{background:#eee}
            </style></head><body><h1>Laporan Pergerakan Stok</h1>';
            $html .= '<p>Total mutasi: ' . (int) $data['total'] . ' | Dicetak: '
                . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';

            foreach ($columns as $column) {
                $html .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            }
            $html .= '</tr></thead><tbody>';

            foreach ($data['items'] as $index => $item) {
                $html .= '<tr>';
                foreach ($this->movementExportRow($item, $index + 1) as $value) {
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

            return $this->movementExportDownload('mutasi-stok.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->movementExportError($e);
        }
    }

    private function getMovementExportData(): array
    {
        $filters = $this->request->getGet();
        unset($filters['page'], $filters['per_page']);

        $pageSize = 100;
        $first = $this->inventoryService->getMovements(array_merge($filters, [
            'page' => 1,
            'per_page' => $pageSize,
        ]));
        $total = (int) ($first['pagination']['total'] ?? 0);

        if ($total > 5000) {
            throw new InvalidArgumentException(
                'Hasil ekspor melebihi batas 5.000 mutasi. Persempit filter terlebih dahulu.'
            );
        }

        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / $pageSize);

        for ($page = 2; $page <= $pages; $page++) {
            $result = $this->inventoryService->getMovements(array_merge($filters, [
                'page' => $page,
                'per_page' => $pageSize,
            ]));
            $items = array_merge($items, $result['items'] ?? []);
        }

        if (count($items) !== $total) {
            throw new RuntimeException(
                'Jumlah mutasi berubah saat ekspor. Silakan ulangi ekspor.'
            );
        }

        return ['items' => $items, 'total' => $total];
    }

    private function movementExportColumns(): array
    {
        return [
            ['label' => 'No'],
            ['label' => 'Tanggal'],
            ['label' => 'SKU'],
            ['label' => 'Produk'],
            ['label' => 'Batch'],
            ['label' => 'Jenis Mutasi'],
            ['label' => 'Tipe Referensi'],
            ['label' => 'ID Referensi'],
            ['label' => 'Stok Masuk'],
            ['label' => 'Stok Keluar'],
            ['label' => 'Biaya / Unit'],
            ['label' => 'Catatan'],
        ];
    }

    private function movementExportRow(array $item, int $number, bool $neutralizeFormula = false): array
    {
        $text = static function ($value) use ($neutralizeFormula): string {
            $value = (string) ($value ?? '');
            return $neutralizeFormula && preg_match('/^[\s]*[=+\-@]/u', $value)
                ? "'" . $value
                : $value;
        };

        return [
            $number,
            $text($item['movement_date'] ?? ''),
            $text($item['sku'] ?? ''),
            $text($item['product_name'] ?? ''),
            $text($item['batch_number'] ?? ''),
            $text($item['movement_type'] ?? ''),
            $text($item['reference_type'] ?? ''),
            (int) ($item['reference_id'] ?? 0),
            (float) ($item['quantity_in'] ?? 0),
            (float) ($item['quantity_out'] ?? 0),
            (float) ($item['unit_cost'] ?? 0),
            $text($item['notes'] ?? ''),
        ];
    }

    private function movementExportDownload(string $filename, string $content, string $mime): ResponseInterface
    {
        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

    private function movementExportError(Throwable $e): ResponseInterface
    {
        if ($e instanceof InvalidArgumentException) {
            return $this->response->setStatusCode(422)->setJSON([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        log_message('error', '[InventoryApiController] Export mutasi gagal: {message}', [
            'message' => $e->getMessage(),
        ]);

        return $this->response->setStatusCode(500)->setJSON([
            'status' => 'error',
            'message' => 'Gagal mengekspor riwayat mutasi stok.',
        ]);
    }

}
