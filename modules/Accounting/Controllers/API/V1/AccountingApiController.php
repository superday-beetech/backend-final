<?php

declare(strict_types=1);

namespace Modules\Accounting\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Accounting\Services\AccountingService;
use Throwable;

final class AccountingApiController extends ApiController
{
    private AccountingService $service;

    public function __construct()
    {
        $this->service = new AccountingService();
    }

    /** GET /api/v1/accounting/setup */
    public function setup(): ResponseInterface
    {
        try {
            return $this->apiOk([
                'accounts' => $this->service->getChartOfAccounts(),
                'mappings' => $this->service->getAccountMappings(),
            ], 'Konfigurasi dasar akuntansi berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat konfigurasi akuntansi.');
        }
    }

    /** GET /api/v1/accounting/chart-of-accounts */
    public function chartOfAccounts(): ResponseInterface
    {
        try {
            return $this->apiOk(
                $this->service->getChartOfAccounts(),
                'Daftar akun berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat daftar akun.');
        }
    }

    /** POST /api/v1/accounting/chart-of-accounts */
    public function createAccount(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();
            if (!is_array($data)) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }

            $id = $this->service->createAccount($data);
            return $this->apiOk(['id' => $id], 'Akun baru berhasil dibuat.', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membuat akun baru.');
        }
    }

    /** GET /api/v1/accounting/account-mappings */
    public function accountMappings(): ResponseInterface
    {
        try {
            return $this->apiOk(
                $this->service->getAccountMappings(),
                'Pemetaan akun berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat pemetaan akun.');
        }
    }

    /** PUT /api/v1/accounting/account-mappings */
    public function updateAccountMapping(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();
            if (!is_array($data)) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }

            $this->service->updateAccountMapping(
                (string) ($data['mapping_key'] ?? ''),
                (int) ($data['account_id'] ?? 0),
                ($data['scope'] ?? 'organization') === 'unit'
            );

            return $this->apiOk(null, 'Pemetaan akun berhasil diperbarui.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memperbarui pemetaan akun.');
        }
    }

    /** POST /api/v1/accounting/backfill-purchase-cycle */
    public function backfillPurchaseCycle(): ResponseInterface
    {
        try {
            return $this->apiOk(
                $this->service->backfillPurchaseCycle(
                    $this->service->currentUserId(),
                    $this->service->currentTenant()
                ),
                'Backfill jurnal transaksi procurement selesai.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal melakukan backfill jurnal procurement.');
        }
    }

    /** POST /api/v1/accounting/backfill-sales-cycle */
    public function backfillSalesCycle(): ResponseInterface
    {
        try {
            return $this->apiOk(
                $this->service->backfillSalesCycle(
                    $this->service->currentUserId(),
                    $this->service->currentTenant()
                ),
                'Backfill jurnal penjualan dan pembayaran pelanggan selesai.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal melakukan backfill jurnal penjualan.');
        }
    }

    /** POST /api/v1/accounting/close-period */
    public function closePeriod(): ResponseInterface
    {
        try {
            $data = $this->getRequestData();
            if (!is_array($data)) {
                return $this->apiFail('Payload JSON tidak valid.', 400);
            }

            return $this->apiOk(
                $this->service->closePeriod(
                    (int) ($data['year'] ?? 0),
                    (int) ($data['month'] ?? 0),
                    $this->service->currentUserId()
                ),
                'Periode akuntansi berhasil ditutup.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menutup periode akuntansi.');
        }
    }

    /** GET /api/v1/accounting/journal-entries */
    public function journalEntries(): ResponseInterface
    {
        try {
            return $this->apiOk(
                $this->service->getJournalEntries([
                    'page' => $this->request->getGet('page'),
                    'per_page' => $this->request->getGet('per_page'),
                    'date_from' => $this->request->getGet('date_from'),
                    'date_to' => $this->request->getGet('date_to'),
                    'search' => $this->request->getGet('search'),
                ]),
                'Daftar jurnal berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat daftar jurnal.');
        }
    }

    /** GET /api/v1/accounting/journal-entries/{id} */
    public function journalDetail($id = null): ResponseInterface
    {
        $journalId = filter_var($id, FILTER_VALIDATE_INT);
        if ($journalId === false || $journalId < 1) {
            return $this->apiFail('ID jurnal tidak valid.', 400);
        }

        try {
            return $this->apiOk(
                $this->service->getJournalDetail((int) $journalId),
                'Detail jurnal berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat detail jurnal.');
        }
    }

    /** GET /api/v1/accounting/financial-statements */
    public function financialStatements(): ResponseInterface
    {
        try {
            $dateFrom = (string) ($this->request->getGet('date_from') ?? date('Y-m-01'));
            $dateTo = (string) ($this->request->getGet('date_to') ?? date('Y-m-d'));
            return $this->apiOk(
                $this->service->getFinancialStatements($dateFrom, $dateTo),
                'Laporan laba rugi dan neraca berhasil dihitung.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menghitung laporan keuangan.');
        }
    }

    /** GET /api/v1/accounting/trial-balance */
    public function trialBalance(): ResponseInterface
    {
        try {
            $dateFrom = (string) ($this->request->getGet('date_from') ?? date('Y-m-01'));
            $dateTo = (string) ($this->request->getGet('date_to') ?? date('Y-m-d'));

            return $this->apiOk(
                $this->service->getTrialBalance($dateFrom, $dateTo),
                'Neraca saldo berhasil dihitung.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menghitung neraca saldo.');
        }
    }

    /** GET /api/v1/accounting/general-ledger/{accountId} */
    public function generalLedger($accountId = null): ResponseInterface
    {
        $id = filter_var($accountId, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->apiFail('ID akun tidak valid.', 400);
        }

        try {
            $dateFrom = (string) ($this->request->getGet('date_from') ?? date('Y-m-01'));
            $dateTo = (string) ($this->request->getGet('date_to') ?? date('Y-m-d'));

            return $this->apiOk(
                $this->service->getGeneralLedger((int) $id, $dateFrom, $dateTo),
                'Buku besar berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat buku besar.');
        }
    }

    /** GET /api/v1/accounting/reconciliation */
    public function reconciliation(): ResponseInterface
    {
        try {
            $dateFrom = (string) ($this->request->getGet('date_from') ?? date('Y-m-01'));
            $dateTo = (string) ($this->request->getGet('date_to') ?? date('Y-m-d'));
            return $this->apiOk(
                $this->service->getReconciliation($dateFrom, $dateTo),
                'Rekonsiliasi jurnal berhasil dihitung.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal melakukan rekonsiliasi jurnal.');
        }
    }

    /** GET /api/v1/accounting/tax-report */
    public function taxReport(): ResponseInterface
    {
        try {
            $dateFrom = (string) ($this->request->getGet('date_from') ?? date('Y-m-01'));
            $dateTo = (string) ($this->request->getGet('date_to') ?? date('Y-m-d'));
            return $this->apiOk(
                $this->service->getTaxReport($dateFrom, $dateTo),
                'Ringkasan pajak akuntansi berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat ringkasan pajak akuntansi.');
        }
    }
}
