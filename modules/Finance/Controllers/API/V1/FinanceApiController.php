<?php

declare(strict_types=1);

namespace Modules\Finance\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use Modules\Finance\Services\FinanceService;
use RuntimeException;
use Throwable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Dompdf\Dompdf;
use Dompdf\Options;

class FinanceApiController extends ApiController
{
    private function currentTenant(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }
        return [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    /**
     * GET /api/v1/finance/supplier-payments
     */
    public function supplierPayments(): ResponseInterface
    {
        return $this->getTransactions(
            'supplier_payments',
            'payment_date',
            'Daftar pembayaran supplier berhasil diambil.',
            'Gagal mengambil pembayaran supplier.'
        );
    }

    /**
     * GET /api/v1/finance/customer-payments
     */
    public function customerPayments(): ResponseInterface
    {
        return $this->getTransactions(
            'customer_payments',
            'payment_date',
            'Daftar pembayaran customer berhasil diambil.',
            'Gagal mengambil pembayaran customer.'
        );
    }

    /**
     * GET /api/v1/finance/cash-transfers
     */
    public function cashTransfers(): ResponseInterface
    {
        return $this->getTransactions(
            'cash_transfers',
            'transfer_date',
            'Daftar transfer kas/bank berhasil diambil.',
            'Gagal mengambil transfer kas/bank.'
        );
    }

    /**
     * GET /api/v1/finance/expenses
     */
    public function expenses(): ResponseInterface
    {
        return $this->getTransactions(
            'expenses',
            'expense_date',
            'Daftar pengeluaran berhasil diambil.',
            'Gagal mengambil pengeluaran.'
        );
    }

    /**
     * GET /api/v1/finance/cash-transactions
     */
    public function cashTransactions(): ResponseInterface
    {
        return $this->getTransactions(
            'cash_transactions',
            'transaction_date',
            'Daftar transaksi kas berhasil diambil.',
            'Gagal mengambil transaksi kas.'
        );
    }

    /**
     * POST /api/v1/finance/supplier-payments
     */
    public function createSupplierPayments(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();

            if ($data instanceof ResponseInterface) {
                return $data;
            }

            $userId = $this->requireUserId();

            if ($userId instanceof ResponseInterface) {
                return $userId;
            }

            $financeService = new FinanceService();
            if (array_key_exists('allocations', $data)) {
                if (!is_array($data['allocations'])) {
                    return $this->apiFail('Daftar alokasi invoice harus berupa array.', 422);
                }

                $result = $financeService->createSupplierPaymentWithAllocations(
                    $data,
                    $data['allocations'],
                    $userId
                );

                return $this->apiOk(
                    $result,
                    'Pembayaran supplier berhasil dicatat dan dialokasikan ke beberapa invoice.'
                );
            }

            if (!empty($data['purchase_invoice_id'])) {
                $result = $financeService->createSupplierPaymentForInvoice(
                    $data,
                    (int) $data['purchase_invoice_id'],
                    $userId
                );

                return $this->apiOk(
                    $result,
                    'Pembayaran supplier berhasil dicatat dan dialokasikan ke invoice.'
                );
            }

            $paymentId = $financeService->createSupplierPayment($data, $userId);
            return $this->apiOk(
                ['id' => $paymentId],
                'Pembayaran supplier berhasil dicatat.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message(
                'error',
                '[FinanceApiController::createSupplierPayment] '
                    . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mencatat pembayaran supplier.',
                500
            );
        }
    }


    /**
     * POST /api/v1/finance/void-supplier-payments/{id}
     */
    public function voidSupplierPayments($id = null): ResponseInterface
    {
        try {
            $paymentId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($paymentId === false) {
                return $this->apiFail('ID pembayaran supplier tidak valid.', 400);
            }
            $data = $this->getRequestData();
            if ($data instanceof ResponseInterface) {
                return $data;
            }
            $userId = $this->requireUserId();
            if ($userId instanceof ResponseInterface) {
                return $userId;
            }
            (new FinanceService())->voidSupplierPayment(
                (int) $paymentId,
                (string) ($data['reason'] ?? ''),
                $userId
            );
            return $this->apiOk(['id' => (int) $paymentId, 'status' => 'void'], 'Pembayaran supplier berhasil dibatalkan dengan jurnal pembalik.');
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[FinanceApiController::voidSupplierPayments] ' . $e->getMessage());
            return $this->apiFail('Gagal membatalkan pembayaran supplier.', 500);
        }
    }

    /**
     * POST /api/v1/finance/cash-transfers
     */
    public function createCashTransfers(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();
            if ($data instanceof ResponseInterface) {
                return $data;
            }

            $userId = $this->requireUserId();
            if ($userId instanceof ResponseInterface) {
                return $userId;
            }

            $result = (new FinanceService())->createCashTransfer($data, $userId);
            return $this->apiOk($result, 'Transfer kas/bank berhasil diposting.');
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[FinanceApiController::createCashTransfer] ' . $e->getMessage());
            return $this->apiFail('Gagal memproses transfer kas/bank.', 500);
        }
    }

    /**
     * POST /api/v1/finance/customer-payments
     */
    public function createCustomerPayments(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();

            if ($data instanceof ResponseInterface) {
                return $data;
            }

            $userId = $this->requireUserId();

            if ($userId instanceof ResponseInterface) {
                return $userId;
            }

            $paymentId = (new FinanceService())
                ->createCustomerPayment($data, $userId);

            return $this->apiOk(
                ['id' => $paymentId],
                'Pembayaran customer berhasil dicatat.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message(
                'error',
                '[FinanceApiController::createCustomerPayment] '
                    . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mencatat pembayaran customer.',
                500
            );
        }
    }

    /**
     * POST /api/v1/finance/expenses
     */
    public function createExpenses(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();

            if ($data instanceof ResponseInterface) {
                return $data;
            }

            $userId = $this->requireUserId();

            if ($userId instanceof ResponseInterface) {
                return $userId;
            }

            $expenseId = (new FinanceService())
                ->createExpense($data, $userId);

            return $this->apiOk(
                ['id' => $expenseId],
                'Pengeluaran berhasil dicatat.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message(
                'error',
                '[FinanceApiController::createExpense] '
                    . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mencatat pengeluaran.',
                500
            );
        }
    }

    /**
     * GET /api/v1/finance/outstanding/{type}/{referenceId}
     *
     * type: supplier | customer
     */
    public function outstandings(
        string $type,
        int $referenceId
    ): ResponseInterface {
        try {
            if (!in_array($type, ['supplier', 'customer', 'sale'], true)) {
                return $this->apiFail('Jenis tagihan tidak valid.', 422);
            }
            if ($referenceId < 1) {
                return $this->apiFail(
                    'Reference ID tidak valid.',
                    422
                );
            }

            $result = (new FinanceService())->getOutstanding(
                $type,
                $referenceId
            );

            return $this->apiOk(
                $result,
                'Informasi outstanding berhasil diambil.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message(
                'error',
                '[FinanceApiController::outstanding] '
                    . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mengambil informasi outstanding.',
                500
            );
        }
    }

    /**
     * Helper untuk mengambil daftar transaksi.
     *
     * Nama tabel dan kolom tanggal berasal dari FinanceService.
     */
    private function getTransactions(
        string $table,
        string $dateColumn,
        string $successMessage,
        string $errorMessage
    ): ResponseInterface {
        try {
            $tenant = $this->currentTenant();
            $db = Database::connect(config(DatabaseConnect::class)->con);
            $builder = $db->table($table)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id']);

            
            if ($table === 'supplier_payments') {
                $builder->select(
                    "supplier_payments.*,
                     (SELECT GROUP_CONCAT(pi.invoice_number ORDER BY pi.invoice_date SEPARATOR ', ')
                        FROM supplier_payment_allocations spa
                        INNER JOIN purchase_invoices pi
                            ON pi.id = spa.purchase_invoice_id
                           AND pi.organization_id = spa.organization_id
                           AND pi.organization_unit_id = spa.organization_unit_id
                       WHERE spa.supplier_payment_id = supplier_payments.id
                         AND spa.organization_id = supplier_payments.organization_id
                         AND spa.organization_unit_id = supplier_payments.organization_unit_id
                     ) AS invoice_numbers",
                    false
                );
            }
$dateFrom = trim((string) $this->request->getGet('date_from'));
            $dateTo   = trim((string) $this->request->getGet('date_to'));

            foreach (['date_from' => $dateFrom, 'date_to' => $dateTo] as $field => $value) {
                if ($value === '') {
                    continue;
                }
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                    return $this->apiFail("Format {$field} harus YYYY-MM-DD.", 422);
                }
            }

            if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
                return $this->apiFail('date_from tidak boleh melebihi date_to.', 422);
            }

            // Batas hari penuh: aman untuk kolom DATE maupun DATETIME.
            if ($dateFrom !== '') {
                $builder->where($dateColumn . ' >=', $dateFrom . ' 00:00:00');
            }
            if ($dateTo !== '') {
                $builder->where($dateColumn . ' <=', $dateTo . ' 23:59:59');
            }

            // Filter opsional untuk pelunasan piutang POS.
            $saleId = (int) $this->request->getGet('sale_id');
            if ($table === 'customer_payments' && $saleId > 0) {
                $builder->where('sale_id', $saleId);
            }

            $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPage = min(200, max(1, (int) ($this->request->getGet('per_page') ?? 100)));

            $total = (clone $builder)->countAllResults();

            $data = $builder
                ->orderBy($dateColumn, 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($perPage, ($page - 1) * $perPage)
                ->get()
                ->getResultArray();

            return $this->apiOk([
                'items'      => $data,
                'pagination' => [
                    'current_page' => $page,
                    'per_page'     => $perPage,
                    'total'        => $total,
                    'last_page'    => (int) ceil($total / $perPage),
                ],
            ], $successMessage);
        } catch (Throwable $e) {
            log_message('error', '[FinanceApiController::getTransactions] ' . $e->getMessage());

            return $this->apiFail($errorMessage, 500);
        }
    }


    public function supplierPaymentsExportCsv(): ResponseInterface { return $this->exportFinance('supplier_payments', 'payment_date', 'Pembayaran Supplier', 'csv'); }
    public function supplierPaymentsExportExcel(): ResponseInterface { return $this->exportFinance('supplier_payments', 'payment_date', 'Pembayaran Supplier', 'xlsx'); }
    public function supplierPaymentsExportPdf(): ResponseInterface { return $this->exportFinance('supplier_payments', 'payment_date', 'Pembayaran Supplier', 'pdf'); }
    public function customerPaymentsExportCsv(): ResponseInterface { return $this->exportFinance('customer_payments', 'payment_date', 'Pembayaran Pelanggan', 'csv'); }
    public function customerPaymentsExportExcel(): ResponseInterface { return $this->exportFinance('customer_payments', 'payment_date', 'Pembayaran Pelanggan', 'xlsx'); }
    public function customerPaymentsExportPdf(): ResponseInterface { return $this->exportFinance('customer_payments', 'payment_date', 'Pembayaran Pelanggan', 'pdf'); }
    public function expensesExportCsv(): ResponseInterface { return $this->exportFinance('expenses', 'expense_date', 'Pengeluaran', 'csv'); }
    public function expensesExportExcel(): ResponseInterface { return $this->exportFinance('expenses', 'expense_date', 'Pengeluaran', 'xlsx'); }
    public function expensesExportPdf(): ResponseInterface { return $this->exportFinance('expenses', 'expense_date', 'Pengeluaran', 'pdf'); }
    public function cashTransfersExportCsv(): ResponseInterface { return $this->exportFinance('cash_transfers', 'transfer_date', 'Transfer Kas/Bank', 'csv'); }
    public function cashTransfersExportExcel(): ResponseInterface { return $this->exportFinance('cash_transfers', 'transfer_date', 'Transfer Kas/Bank', 'xlsx'); }
    public function cashTransfersExportPdf(): ResponseInterface { return $this->exportFinance('cash_transfers', 'transfer_date', 'Transfer Kas/Bank', 'pdf'); }
    public function cashTransactionsExportCsv(): ResponseInterface { return $this->exportFinance('cash_transactions', 'transaction_date', 'Transaksi Kas', 'csv'); }
    public function cashTransactionsExportExcel(): ResponseInterface { return $this->exportFinance('cash_transactions', 'transaction_date', 'Transaksi Kas', 'xlsx'); }
    public function cashTransactionsExportPdf(): ResponseInterface { return $this->exportFinance('cash_transactions', 'transaction_date', 'Transaksi Kas', 'pdf'); }

    private function exportFinance(string $table, string $dateColumn, string $title, string $format): ResponseInterface
    {
        $bufferLevel = ob_get_level();
        $spreadsheet = null;
        try {
            $tenant = $this->currentTenant();
            $db = Database::connect(config(DatabaseConnect::class)->con);
            $builder = $db->table($table)->select($table . '.*')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id']);

            $dateFrom = trim((string) ($this->request->getGet('date_from') ?? ''));
            $dateTo = trim((string) ($this->request->getGet('date_to') ?? ''));
            foreach (['date_from' => $dateFrom, 'date_to' => $dateTo] as $field => $value) {
                if ($value === '') continue;
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                    return $this->apiFail("Format {$field} harus YYYY-MM-DD.", 422);
                }
            }
            if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
                return $this->apiFail('date_from tidak boleh melebihi date_to.', 422);
            }
            if ($dateFrom !== '') $builder->where($dateColumn . ' >=', $dateFrom . ' 00:00:00');
            if ($dateTo !== '') $builder->where($dateColumn . ' <=', $dateTo . ' 23:59:59');

            $saleId = (int) ($this->request->getGet('sale_id') ?? 0);
            if ($table === 'customer_payments' && $saleId > 0) $builder->where('sale_id', $saleId);

            $selectedIds = $this->request->getGet('selected_ids');
            if (is_string($selectedIds) && trim($selectedIds) !== '') {
                $selectedIds = explode(',', $selectedIds);
            }
            if ($selectedIds !== null && $selectedIds !== '') {
                if (! is_array($selectedIds) || count($selectedIds) > 5000) {
                    return $this->apiFail('selected_ids harus berupa daftar ID yang valid (maksimal 5.000).', 422);
                }
                $normalizedIds = [];
                foreach ($selectedIds as $selectedId) {
                    $validatedId = filter_var($selectedId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($validatedId === false) {
                        return $this->apiFail('selected_ids berisi ID yang tidak valid.', 422);
                    }
                    $normalizedIds[] = (int) $validatedId;
                }
                if ($normalizedIds === []) {
                    return $this->apiFail('Pilih minimal satu ID untuk filter selected_ids.', 422);
                }
                $builder->whereIn($table . '.id', array_values(array_unique($normalizedIds)));
            }

            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $searchColumns = [
                'supplier_payments' => ['supplier_payments.payment_number', 'supplier_payments.reference_number', 'supplier_payments.notes', 'supplier_payments.payment_method', 'supplier_payments.purchase_order_id', 'suppliers.name'],
                'customer_payments' => ['customer_payments.payment_number', 'customer_payments.reference_number', 'customer_payments.notes', 'customer_payments.payment_method', 'customer_payments.distribution_order_id', 'customers.name'],
                'expenses' => ['expense_number', 'category', 'description', 'payment_method', 'reference_number', 'notes'],
                'cash_transactions' => ['transaction_number', 'transaction_type', 'reference_type', 'reference_id', 'description', 'payment_method'],
                'cash_transfers' => ['transfer_number', 'from_payment_method', 'to_payment_method', 'reference_number', 'notes'],
            ][$table] ?? [];
            if ($search !== '' && $table === 'customer_payments') {
                // Customer dapat berupa master bersama (organization_id NULL)
                // atau master milik organisasi aktif. Jangan ikutkan nama tenant lain.
                $builder->join(
                    'customers',
                    'customers.id = customer_payments.customer_id'
                        . ' AND (customers.organization_id IS NULL'
                        . ' OR customers.organization_id = ' . (int) $tenant['organization_id'] . ')',
                    'left'
                );
            }
            if ($search !== '' && $table === 'supplier_payments') {
                $builder->join('suppliers', 'suppliers.id = supplier_payments.supplier_id AND suppliers.organization_id = ' . (int) $tenant['organization_id'], 'left');
            }
            if ($search !== '' && $searchColumns !== []) {
                $builder->groupStart();
                foreach ($searchColumns as $index => $column) {
                    if ($index === 0) $builder->like($column, $search);
                    else $builder->orLike($column, $search);
                }
                $builder->groupEnd();
            }

            $total = (clone $builder)->countAllResults();
            if ($total > 5000) return $this->apiFail('Hasil ekspor melebihi batas 5.000 baris. Persempit filter terlebih dahulu.', 422);
            $items = $builder->orderBy($table . '.' . $dateColumn, 'DESC')->orderBy($table . '.id', 'DESC')->get()->getResultArray();
            if (count($items) !== $total) throw new RuntimeException('Jumlah data berubah saat ekspor. Silakan ulangi.');

            $columns = array_values(array_filter(
                $db->getFieldNames($table),
                static fn (string $key): bool => ! in_array($key, ['organization_id', 'organization_unit_id'], true)
            ));
            if ($format === 'csv') {
                $stream = fopen('php://temp', 'r+');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [$title]);
                fputcsv($stream, ['Jumlah data', $total]);
                fputcsv($stream, ['Dicetak', date('Y-m-d H:i:s')]);
                fputcsv($stream, []);
                fputcsv($stream, $columns);
                foreach ($items as $item) {
                    $row = [];
                    foreach ($columns as $key) {
                        $value = (string) ($item[$key] ?? '');
                        $row[] = preg_match('/^\s*[=\-+@]/u', $value) ? "'" . $value : $value;
                    }
                    fputcsv($stream, $row);
                }
                rewind($stream); $output = (string) stream_get_contents($stream); fclose($stream);
                return $this->financeDownload(strtolower(str_replace(' ', '-', $title)) . '.csv', $output, 'text/csv; charset=UTF-8');
            }
            if ($format === 'xlsx') {
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle(substr($title, 0, 31));
                $last = Coordinate::stringFromColumnIndex(max(1, count($columns)));
                $sheet->mergeCells("A1:{$last}1"); $sheet->setCellValue('A1', $title);
                $sheet->mergeCells("A2:{$last}2"); $sheet->setCellValue('A2', 'Jumlah data: ' . $total);
                foreach ($columns as $i => $key) $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '4', $key);
                $rowNo = 5;
                foreach ($items as $item) {
                    foreach ($columns as $i => $key) {
                        $cell = Coordinate::stringFromColumnIndex($i + 1) . $rowNo;
                        $value = $item[$key] ?? '';
                        if (is_numeric($value) && !is_string($value)) $sheet->setCellValue($cell, $value);
                        else $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                    }
                    $rowNo++;
                }
                $sheet->getStyle("A1:{$last}4")->getFont()->setBold(true);
                $sheet->freezePane('A5');
                ob_start(); (new Xlsx($spreadsheet))->save('php://output'); $output = (string) ob_get_clean();
                return $this->financeDownload(strtolower(str_replace(' ', '-', $title)) . '.xlsx', $output, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            }
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans;font-size:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}</style></head><body><h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2><p>Jumlah: ' . $total . ' | Dicetak: ' . date('Y-m-d H:i:s') . '</p><table><thead><tr>';
            foreach ($columns as $key) $html .= '<th>' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($items as $item) {
                $html .= '<tr>';
                foreach ($columns as $key) $html .= '<td>' . htmlspecialchars((string) ($item[$key] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';
            $options = new Options(); $options->set('isRemoteEnabled', false); $options->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($options); $pdf->loadHtml($html, 'UTF-8'); $pdf->setPaper('A4', 'landscape'); $pdf->render();
            return $this->financeDownload(strtolower(str_replace(' ', '-', $title)) . '.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
            log_message('error', '[FinanceApiController::exportFinance] ' . $e->getMessage());
            return $this->apiFail('Gagal mengekspor laporan keuangan.', 500);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) $spreadsheet->disconnectWorksheets();
        }
    }

    /** GET /api/v1/finance/receivables-aging */
    public function receivablesAging(): ResponseInterface
    {
        try {
            $asOfDate = trim((string) ($this->request->getGet('as_of_date') ?? date('Y-m-d')));
            return $this->apiOk(
                (new FinanceService())->getReceivablesAging($asOfDate),
                'Aging piutang berhasil dimuat.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[FinanceApiController::receivablesAging] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat aging piutang.', 500);
        }
    }

    /** GET /api/v1/finance/payables-aging */
    public function payablesAging(): ResponseInterface
    {
        try {
            $asOfDate = trim((string) ($this->request->getGet('as_of_date') ?? date('Y-m-d')));
            return $this->apiOk(
                (new FinanceService())->getPayablesAging($asOfDate),
                'Aging hutang berhasil dimuat.'
            );
        } catch (RuntimeException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[FinanceApiController::payablesAging] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat aging hutang.', 500);
        }
    }

    private function financeDownload(string $filename, string $content, string $mime): ResponseInterface
    {
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

}
