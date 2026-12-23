<?php

declare(strict_types=1);

namespace Modules\Procurement\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Procurement\Services\PurchaseInvoiceService;
use Throwable;
use RuntimeException;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Dompdf\Options;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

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
    /** GET /purchase-invoice/receipt-invoices/{receiptId} */
    public function receiptInvoices($receiptId = null)
    {
        $receiptId = $this->validId($receiptId);
        if ($receiptId === null) {
            return $this->apiFail('ID Goods Receipt tidak valid.', 400);
        }
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            return $this->apiOk(
                $this->service->invoicesForReceipt($receiptId, $search),
                'Daftar invoice supplier yang terhubung ke Goods Receipt berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil invoice supplier terkait Goods Receipt.');
        }
    }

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

    /** POST /purchase-invoice/{id}/link-receipts */
    public function linkReceipts($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->apiFail('ID invoice tidak valid.', 400);
        }
        try {
            $data = $this->getRequestData();
            if (!is_array($data) || !is_array($data['items'] ?? null)) {
                return $this->apiFail('Daftar pemetaan Goods Receipt tidak valid.', 400);
            }
            $this->service->linkReceipts($id, $data['items'], $this->service->currentUserId());
            return $this->apiOk($this->service->show($id), 'Invoice draft berhasil dihubungkan ke Goods Receipt.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menghubungkan invoice ke Goods Receipt.');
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

    public function exportCsv(): ResponseInterface
    {
        try {
            $data = $this->getInvoiceExportData();
            $columns = $this->invoiceExportColumns();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN INVOICE PEMBELIAN']);
            fputcsv($stream, ['Total Invoice', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            fputcsv($stream, array_column($columns, 'label'));
            foreach ($data['items'] as $item) {
                $row = [];
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
                    $row[] = $column['type'] === 'number' ? (float) $value : $this->exportSafeText($value);
                }
                fputcsv($stream, $row);
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->exportDownload('purchase-invoice.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $spreadsheet = null;
        $bufferLevel = ob_get_level();
        try {
            $data = $this->getInvoiceExportData();
            $columns = $this->invoiceExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Invoice Pembelian');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN INVOICE PEMBELIAN');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Invoice: ' . $data['total']);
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
            return $this->exportDownload('purchase-invoice.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            return $this->exportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) $spreadsheet->disconnectWorksheets();
        }
    }

    public function exportPdf(): ResponseInterface
    {
        try {
            $data = $this->getInvoiceExportData();
            $columns = $this->invoiceExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}</style></head><body><h1>Laporan Invoice Pembelian</h1>';
            $html .= '<p>Total invoice: ' . (int) $data['total'] . ' | Dicetak: ' . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';
            foreach ($columns as $column) $html .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($data['items'] as $item) {
                $html .= '<tr>';
                foreach ($columns as $column) {
                    $html .= '<td>' . htmlspecialchars((string) ($item[$column['field']] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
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
            return $this->exportDownload('purchase-invoice.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    private function getInvoiceExportData(): array
    {
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        if ($status !== '' && !in_array($status, ['draft', 'verified', 'posted', 'void'], true)) {
            throw new InvalidArgumentException('Status invoice tidak valid.');
        }
        $supplierId = $this->request->getGet('supplier_id');
        if ($supplierId !== null && $supplierId !== '' && (!ctype_digit((string) $supplierId) || (int) $supplierId < 1)) {
            throw new InvalidArgumentException('supplier_id tidak valid.');
        }
        $filters = [
            'search' => trim((string) ($this->request->getGet('search') ?? '')),
            'status' => $status,
            'supplier_id' => $supplierId,
            'page' => 1,
            'per_page' => 100,
        ];
        $first = $this->service->index($filters);
        $total = (int) ($first['pagination']['total'] ?? 0);
        if ($total > 5000) {
            throw new InvalidArgumentException('Hasil ekspor melebihi batas 5.000 invoice. Persempit filter terlebih dahulu.');
        }
        $items = $first['items'] ?? [];
        $pages = (int) ceil($total / 100);
        for ($page = 2; $page <= $pages; $page++) {
            $filters['page'] = $page;
            $result = $this->service->index($filters);
            $items = array_merge($items, $result['items'] ?? []);
        }
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah invoice berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total];
    }

    private function invoiceExportColumns(): array
    {
        return [
            ['label' => 'Nomor Invoice', 'field' => 'invoice_number', 'type' => 'text'],
            ['label' => 'Nomor Invoice Supplier', 'field' => 'supplier_invoice_number', 'type' => 'text'],
            ['label' => 'Supplier', 'field' => 'supplier_name', 'type' => 'text'],
            ['label' => 'Tanggal Invoice', 'field' => 'invoice_date', 'type' => 'text'],
            ['label' => 'Jatuh Tempo', 'field' => 'due_date', 'type' => 'text'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'text'],
            ['label' => 'Subtotal', 'field' => 'subtotal', 'type' => 'number'],
            ['label' => 'Diskon', 'field' => 'discount_amount', 'type' => 'number'],
            ['label' => 'Pajak', 'field' => 'tax_amount', 'type' => 'number'],
            ['label' => 'Biaya Lain', 'field' => 'other_charges', 'type' => 'number'],
            ['label' => 'Total', 'field' => 'total_amount', 'type' => 'number'],
            ['label' => 'Pembayaran Dialokasikan', 'field' => 'allocated_payment_amount', 'type' => 'number'],
            ['label' => 'Sisa Hutang', 'field' => 'outstanding_amount', 'type' => 'number'],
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
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
        log_message('error', '[PurchaseInvoiceApiController] Export gagal: {message}', ['message' => $e->getMessage()]);
        return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => 'Gagal mengekspor invoice pembelian.']);
    }

}
