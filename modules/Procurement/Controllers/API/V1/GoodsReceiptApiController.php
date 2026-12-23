<?php

declare(strict_types=1);

namespace Modules\Procurement\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Services\InventoryService;
use Modules\Inventory\Services\Receipt\GoodsReceiptPostingService;
use Modules\Procurement\Services\ProcurementService;
use RuntimeException;
use Throwable;
use InvalidArgumentException;
use Dompdf\Options;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Semua logika bisnis ada di service:
 *  - ProcurementService::createGoodsReceipt()  (draft)
 *  - InventoryService::postGoodsReceipt()      (posting stok)
 *
 * Pasang filter permission di route, terpisah untuk create dan post
 * (post mengubah stok), mis. procurement.gr.create dan procurement.gr.post.
 */
class GoodsReceiptApiController extends ApiController
{
    protected $db;

    protected ProcurementService $procurementService;
    protected InventoryService $inventoryService;


    public function __construct()
    {
        $dbGroup = config(DatabaseConnect::class);
        $this->db = Database::connect($dbGroup->con);

        $this->procurementService = new ProcurementService();
        $this->inventoryService = new InventoryService();
    }

    private function respondError(string $message, int $status): ResponseInterface
    {
        return $this->apiFail(
            ApiErrorCode::fromHttpStatus($status),
            $message,
            statusOverride: $status
        );
    }


    /**
     * Header + item GR, dibatasi tenant.
     *
     * Progress item:
     * - quantity_received_total: akumulasi GR posted.
     * - quantity_reserved_total: akumulasi GR draft.
     * - quantity_remaining: sisa PO setelah posted dan draft.
     *
     * Batch ditampilkan dalam satuan dasar produk karena product_batches
     * menyimpan received_quantity dalam satuan dasar.
     */
    private function loadReceiptDetail(int $id, array $tenant): ?array
    {
        $receipt = $this->db->table('goods_receipts gr')
            ->select([
                'gr.*',
                'po.order_number',
                'po.supplier_id',
                's.name AS supplier_name',
                's.phone AS supplier_phone',
                's.email AS supplier_email',
                's.address AS supplier_address',
            ])
            ->join(
                'purchase_orders po',
                'po.id = gr.purchase_order_id'
                    . ' AND po.organization_id = gr.organization_id'
                    . ' AND po.organization_unit_id = gr.organization_unit_id',
                'left'
            )
            ->join(
                'suppliers s',
                's.id = po.supplier_id AND s.organization_id = po.organization_id',
                'left'
            )
            ->where('gr.id', $id)
            ->where('gr.organization_id', $tenant['organization_id'])
            ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
            ->where('gr.deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$receipt) {
            return null;
        }

        $items = $this->db->table('goods_receipt_items gri')
            ->select([
                'gri.id',
                'gri.goods_receipt_id',
                'gri.purchase_order_item_id',
                'gri.product_id',
                'gri.quantity_received',
                'gri.unit_id',
                'gri.conversion_factor',
                'gri.quantity_base',
                'gri.unit_cost',
                'gri.notes',

                'poi.quantity AS ordered_quantity',
                'poi.quantity_base AS ordered_quantity_base',

                'p.sku',
                'p.name AS product_name',

                'u.name AS unit_name',
                'u.abbreviation AS unit_abbreviation',
            ])
            ->join(
                'purchase_order_items poi',
                'poi.id = gri.purchase_order_item_id',
                'left'
            )
            ->join(
                'products p',
                'p.id = gri.product_id',
                'left'
            )
            ->join(
                'units u',
                'u.id = gri.unit_id',
                'left'
            )
            ->where('gri.goods_receipt_id', $id)
            ->orderBy('gri.id', 'ASC')
            ->get()
            ->getResultArray();

        if (empty($items)) {
            $receipt['items'] = [];
            return $receipt;
        }

        // Expose the resolved generic inventory policy to the receipt UI.
        $inventoryPolicies = new \Modules\Inventory\Services\InventoryPolicyService($this->db);
        foreach ($items as &$item) {
            $policy = $inventoryPolicies->resolve(
                (int) $tenant['organization_id'],
                (int) $tenant['organization_unit_id'],
                (int) $item['product_id']
            );
            $item['tracking_method'] = $policy['tracking_method'];
            $item['requires_expiry'] = $policy['requires_expiry'];
            $item['stock_managed'] = $policy['stock_managed'];
        }
        unset($item);

        /*
         * Ambil progres seluruh GR untuk PO yang sama.
         * GR posted = penerimaan aktual.
         * GR draft  = kuantitas yang sedang direservasi.
         *
         * Semua angka di sini memakai satuan item GR/PO,
         * konsisten dengan quantity_received pada PO detail.
         */
        $progressRows = $this->db->query(
            <<<'SQL'
        SELECT
            gri.purchase_order_item_id,

            COALESCE(
                SUM(
                    CASE
                        WHEN gr.status = 'posted'
                        THEN gri.quantity_received
                        ELSE 0
                    END
                ),
                0
            ) AS quantity_received_total,

            COALESCE(
                SUM(
                    CASE
                        WHEN gr.status = 'draft'
                        THEN gri.quantity_received
                        ELSE 0
                    END
                ),
                0
            ) AS quantity_reserved_total

        FROM goods_receipt_items gri

        INNER JOIN goods_receipts gr
            ON gr.id = gri.goods_receipt_id
           AND gr.organization_id = ?
           AND gr.organization_unit_id = ?
           AND gr.deleted_at IS NULL

        WHERE gr.purchase_order_id = ?

        GROUP BY gri.purchase_order_item_id
        SQL,
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $receipt['purchase_order_id'],
            ]
        )->getResultArray();

        $progress = [];

        foreach ($progressRows as $row) {
            $progress[(int) $row['purchase_order_item_id']] = [
                'quantity_received_total' => (string) $row['quantity_received_total'],
                'quantity_reserved_total' => (string) $row['quantity_reserved_total'],
            ];
        }

        /*
         * Ambil batch yang dibuat dari setiap item GR ini.
         * received_quantity dan quantity_remaining pada product_batches
         * disimpan dalam satuan dasar produk.
         */
        $receiptItemIds = array_map(
            static fn (array $item): int => (int) $item['id'],
            $items
        );

        $batchRows = $this->db->table('product_batches pb')
            ->select([
                'pb.id',
                'pb.goods_receipt_item_id',
                'pb.lot_code',
                'pb.batch_number',
                'pb.serial_number',
                'pb.expired_at',
                'pb.received_quantity',
                'pb.quantity_remaining',
                'pb.unit_cost',
                'pb.status',
            ])
            ->where('pb.organization_id', $tenant['organization_id'])
            ->where('pb.organization_unit_id', $tenant['organization_unit_id'])
            ->whereIn('pb.goods_receipt_item_id', $receiptItemIds)
            ->orderBy('pb.id', 'ASC')
            ->get()
            ->getResultArray();

        $batchesByReceiptItem = [];

        foreach ($batchRows as $batch) {
            $receiptItemId = (int) $batch['goods_receipt_item_id'];

            $batchesByReceiptItem[$receiptItemId][] = $batch;
        }

        foreach ($items as &$item) {
            $itemId = (int) $item['id'];
            $poItemId = (int) $item['purchase_order_item_id'];

            $itemProgress = $progress[$poItemId] ?? [
                'quantity_received_total' => '0',
                'quantity_reserved_total' => '0',
            ];

            $ordered = (float) ($item['ordered_quantity'] ?? 0);
            $received = (float) $itemProgress['quantity_received_total'];
            $reserved = (float) $itemProgress['quantity_reserved_total'];

            $remaining = max(0, $ordered - $received - $reserved);

            $item['quantity_received_total'] =
                $itemProgress['quantity_received_total'];

            $item['quantity_reserved_total'] =
                $itemProgress['quantity_reserved_total'];

            $item['quantity_remaining'] = number_format(
                $remaining,
                4,
                '.',
                ''
            );

            $item['batches'] = $batchesByReceiptItem[$itemId] ?? [];
        }

        unset($item);

        $receipt['items'] = $items;

        return $receipt;
    }


    /**
     * GET /goods-receipts
     * Query: search, status, purchase_order_id, page, per_page
     */
    public function index()
    {
        try {
            $tenant = $this->procurementService->currentTenant();

            $page = max(1, (int) $this->request->getGet('page'));
            $perPage = max(
                1,
                min(100, (int) ($this->request->getGet('per_page') ?? 10))
            );

            $search = trim((string) $this->request->getGet('search'));
            $status = trim((string) $this->request->getGet('status'));
            $purchaseOrderId = (int) $this->request->getGet('purchase_order_id');

            $builder = $this->db->table('goods_receipts gr')
                ->select([
                    'gr.*',
                    'po.order_number',
                    's.name AS supplier_name',
                ])
                ->select(
                    '(SELECT COALESCE(SUM(gri.quantity_received), 0)
                       FROM goods_receipt_items gri
                      WHERE gri.goods_receipt_id = gr.id) AS total_quantity',
                    false
                )
                ->select(
                    '(SELECT COUNT(*)
                       FROM goods_receipt_items gri
                      WHERE gri.goods_receipt_id = gr.id) AS item_count',
                    false
                )
                ->select(
                    "(SELECT GROUP_CONCAT(
                        CONCAT(
                            (SELECT SUM(gri2.quantity_received)
                             FROM goods_receipt_items gri2
                             WHERE gri2.goods_receipt_id = gr.id
                               AND gri2.unit_id = u.id),
                            ' ',
                            COALESCE(NULLIF(u.abbreviation, ''), u.name, 'unit')
                        )
                        ORDER BY COALESCE(u.abbreviation, u.name)
                        SEPARATOR ' · '
                    )
                    FROM units u
                    WHERE EXISTS (
                        SELECT 1
                        FROM goods_receipt_items gri3
                        WHERE gri3.goods_receipt_id = gr.id
                          AND gri3.unit_id = u.id
                    )
                    ) AS quantity_summary",
                    false
                )                    FROM (
                        SELECT gri.unit_id, SUM(gri.quantity_received) AS total_qty
                        FROM goods_receipt_items gri
                        WHERE gri.goods_receipt_id = gr.id
                        GROUP BY gri.unit_id
                    ) unit_totals
                    LEFT JOIN units u ON u.id = unit_totals.unit_id
                    ) AS quantity_summary",
                    false
                )
                ->join(
                    'purchase_orders po',
                    'po.id = gr.purchase_order_id
                 AND po.organization_id = gr.organization_id
                 AND po.organization_unit_id = gr.organization_unit_id',
                    'inner'
                )
                ->join(
                    'suppliers s',
                    's.id = po.supplier_id
                 AND s.organization_id = po.organization_id',
                    'left'
                )
                ->where('gr.organization_id', $tenant['organization_id'])
                ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
                ->where('gr.deleted_at', null);

            if ($search !== '') {
                $builder->groupStart()
                    ->like('gr.receipt_number', $search)
                    ->orLike('po.order_number', $search)
                    ->orLike('s.name', $search)
                    ->groupEnd();
            }

            if ($status !== '') {
                $builder->where('gr.status', $status);
            }

            if ($purchaseOrderId > 0) {
                $builder->where('gr.purchase_order_id', $purchaseOrderId);
            }

            $total = (clone $builder)->countAllResults();

            $totalPages = (int) ceil($total / $perPage);

            $receipts = $builder
                ->orderBy('gr.id', 'DESC')
                ->limit($perPage, ($page - 1) * $perPage)
                ->get()
                ->getResultArray();

            return $this->apiOk([
                'items' => $receipts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => $totalPages,
                    'has_next' => $page < $totalPages,
                    'has_prev' => $page > 1,
                ],
            ], 'Daftar penerimaan barang berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal mengambil daftar Goods Receipt.'
            );
        }
    }

    /**
     * GET /goods-receipts/{id}
     */
    public function show($id = null)
    {
        $id = $this->validId($id);

        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $receipt = $this->loadReceiptDetail($id, $this->procurementService->currentTenant());

            if ($receipt === null) {
                return $this->respondError('Goods Receipt tidak ditemukan.', 404);
            }

            return $this->apiOk($receipt, 'Detail Goods Receipt berhasil diambil.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil detail Goods Receipt.');
        }
    }

    /**
     * POST /goods-receipts
     *
     * Payload:
     * {
     *   "receipt_number": "GR-001",
     *   "purchase_order_id": 1,
     *   "received_date": "2026-11-05",
     *   "supplier_delivery_number": "SJ-001",
     *   "notes": "Penerimaan barang",
     *   "items": [
     *     { "purchase_order_item_id": 1, "quantity_received": 100, "notes": null }
     *   ]
     * }
     *
     * unit_cost dari client diabaikan: harga selalu mengikuti item PO.
     */
    public function createGoodsReceipt()
    {
        $data = $this->getRequestData();

        if ($data === null) {
            return $this->apiFail('Payload JSON tidak valid.', 400);
        }

        try {
            $userId = $this->procurementService->currentUserId();

            $receiptId = $this->procurementService->createGoodsReceipt(
                $data,
                $userId
            );

            $tenant = $this->procurementService->currentTenant();

            $receipt = $this->loadReceiptDetail($receiptId, $tenant);

            if (!$receipt) {
                throw new RuntimeException(
                    'Goods Receipt berhasil disimpan tetapi gagal dimuat kembali.'
                );
            }

            return $this->apiOk(
                $receipt,
                'Goods Receipt berhasil dibuat sebagai draft.',
                201
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[GoodsReceiptApiController::createGoodsReceipt] ' . $e->getMessage()
            );

            return $this->handleException(
                $e,
                'Terjadi kesalahan saat membuat Goods Receipt.'
            );
        }
    }

    /**
     * POST /goods-receipts/{id}/post
     *
     * Payload:
     * {
     *   "batch_breakdown": {
     *     "<id item goods receipt>": [
     *       { "batch_number": "BATCH-001", "expired_at": "2027-12-31", "quantity": 60 },
     *       { "batch_number": "BATCH-002", "expired_at": "2028-06-30", "quantity": 40 }
     *     ]
     *   }
     * }
     *
     * quantity batch memakai satuan Goods Receipt; total per item harus sama dengan
     * quantity_received. expired_at wajib dan harus setelah tanggal penerimaan.
     */
    public function postGoodsReceipt($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->respondError('Payload JSON tidak valid.', 400);
            }

            // Batch breakdown hanya diperlukan untuk produk yang memakai tracking lot.
            // Produk tanpa lot/serial dan produk non-stock tetap dapat diposting.
            $batchBreakdown = $data['batch_breakdown'] ?? [];
            if (!is_array($batchBreakdown)) {
                return $this->respondError('Format rincian batch tidak valid.', 422);
            }

            $serialBreakdown = $data['serial_breakdown'] ?? [];
            if (!is_array($serialBreakdown)) {
                return $this->respondError('Format rincian serial tidak valid.', 422);
            }

            $result = $this->inventoryService->postGoodsReceipt(
                $id,
                $batchBreakdown,
                $this->requireUserId(),
                $serialBreakdown
            );

            return $this->apiOk(
                $result,
                'Goods Receipt berhasil diposting. Stok dan batch berhasil dicatat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat mem-posting Goods Receipt.');
        }
    }

    /**
     * DELETE /goods-receipts/{id}   (tambahkan route ini di Routes.php)
     * Soft delete. Hanya GR draft; GR posted ditolak 409.
     */
    public function deleteGoodsReceipt($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $this->procurementService->deleteGoodsReceipt($id);

            return $this->apiOk(null, 'Goods Receipt berhasil dihapus.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat menghapus Goods Receipt.');
        }
    }

    /**
     * POST /goods-receipts/void/{id}
     */
    public function voidGoodsReceipt($id = null): ResponseInterface
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }
        try {
            $data = $this->getRequestData();
            if ($data instanceof ResponseInterface) {
                return $data;
            }
            $userId = $this->procurementService->currentUserId();
            $result = (new GoodsReceiptPostingService())->voidGoodsReceipt(
                $id,
                (string) ($data['reason'] ?? ''),
                $userId
            );
            return $this->apiOk($result, 'Goods Receipt berhasil dibatalkan dengan pembalikan stok dan jurnal.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membatalkan Goods Receipt.');
        }
    }

    public function numberPreview()
    {
        try {
            return $this->apiOk(
                [
                    'receipt_number' => $this->procurementService
                        ->previewGoodsReceiptNumber(),
                ],
                'Preview nomor Goods Receipt berhasil dibuat.'
            );
        } catch (\Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal membuat preview nomor Goods Receipt.'
            );
        }
    }

    /**
     * Ekspor Goods Receipt menggunakan filter daftar yang sama dan cakupan tenant aktif.
     */
    public function exportCsv(): ResponseInterface
    {
        try {
            $data = $this->getGoodsReceiptExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN GOODS RECEIPT']);
            fputcsv($stream, ['Total Data', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            $columns = $this->goodsReceiptExportColumns();
            fputcsv($stream, array_column($columns, 'label'));
            foreach ($data['items'] as $item) {
                $row = [];
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
                    $row[] = $column['type'] === 'number'
                        ? (float) $value
                        : $this->exportSafeText($value);
                }
                fputcsv($stream, $row);
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->exportDownload('goods-receipt.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $spreadsheet = null;
        $bufferLevel = ob_get_level();
        try {
            $data = $this->getGoodsReceiptExportData();
            $columns = $this->goodsReceiptExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Goods Receipt');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN GOODS RECEIPT');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Data: ' . $data['total']);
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
            return $this->exportDownload('goods-receipt.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            return $this->exportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function exportPdf(): ResponseInterface
    {
        try {
            $data = $this->getGoodsReceiptExportData();
            $columns = $this->goodsReceiptExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}</style></head><body><h1>Laporan Goods Receipt</h1>';
            $html .= '<p>Total data: ' . (int) $data['total'] . ' | Dicetak: ' . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';
            foreach ($columns as $column) {
                $html .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($data['items'] as $item) {
                $html .= '<tr>';
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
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
            return $this->exportDownload('goods-receipt.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    private function getGoodsReceiptExportData(): array
    {
        $tenant = $this->procurementService->currentTenant();

        $builder = $this->db->table('goods_receipts gr')
            ->select(['gr.*', 'po.order_number', 's.name AS supplier_name'])
            ->join('purchase_orders po', 'po.id = gr.purchase_order_id AND po.organization_id = gr.organization_id AND po.organization_unit_id = gr.organization_unit_id', 'inner')
            ->join('suppliers s', 's.id = po.supplier_id AND s.organization_id = po.organization_id', 'left')
            ->where('gr.organization_id', $tenant['organization_id'])
            ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
            ->where('gr.deleted_at', null);

        $search = trim((string) ($this->request->getGet('search') ?? ''));
        if ($search !== '') {
            $builder->groupStart()
                ->like('gr.receipt_number', $search)
                ->orLike('po.order_number', $search)
                ->orLike('s.name', $search)
                ->groupEnd();
        }

        $status = trim((string) ($this->request->getGet('status') ?? ''));
        if ($status !== '') {
            if (!in_array($status, ['draft', 'posted', 'cancelled'], true)) {
                throw new InvalidArgumentException('Status Goods Receipt tidak valid.');
            }
            $builder->where('gr.status', $status);
        }

        $rawOrderId = $this->request->getGet('purchase_order_id');
        if ($rawOrderId !== null && $rawOrderId !== '') {
            if (!ctype_digit((string) $rawOrderId) || (int) $rawOrderId < 1) {
                throw new InvalidArgumentException('purchase_order_id tidak valid.');
            }
            $builder->where('gr.purchase_order_id', (int) $rawOrderId);
        }
        $total = (int) (clone $builder)->countAllResults();
        if ($total > 5000) {
            throw new InvalidArgumentException('Hasil ekspor melebihi batas 5.000 baris. Persempit filter terlebih dahulu.');
        }
        $items = $builder->orderBy('gr.id', 'DESC')->limit(5001)->get()->getResultArray();
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah data berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total];
    }

    private function goodsReceiptExportColumns(): array
    {
        return [
            ['label' => 'Nomor GR', 'field' => 'receipt_number', 'type' => 'text'],
            ['label' => 'Nomor PO', 'field' => 'order_number', 'type' => 'text'],
            ['label' => 'Supplier', 'field' => 'supplier_name', 'type' => 'text'],
            ['label' => 'Tanggal Terima', 'field' => 'received_date', 'type' => 'text'],
            ['label' => 'Nomor Surat Jalan', 'field' => 'supplier_delivery_number', 'type' => 'text'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'text'],
            ['label' => 'Catatan', 'field' => 'notes', 'type' => 'text'],
        ];
    }

    private function exportSafeText(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\\s]*[=+\\-@]/u', $text) ? "'" . $text : $text;
    }

    private function exportDownload(string $filename, string $content, string $mime): ResponseInterface
    {
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

    private function exportError(Throwable $e): ResponseInterface
    {
        if ($e instanceof InvalidArgumentException) {
            return $this->response->setStatusCode(422)->setJSON([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
        log_message('error', '[GoodsReceiptApiController] Export gagal: {message}', ['message' => $e->getMessage()]);
        return $this->response->setStatusCode(500)->setJSON([
            'status' => 'error',
            'message' => 'Gagal mengekspor laporan Goods Receipt.',
        ]);
    }


}
