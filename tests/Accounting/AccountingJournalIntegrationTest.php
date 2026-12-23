<?php

declare(strict_types=1);

namespace Tests\Accounting;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Accounting\Services\AccountingService;
use PHPUnit\Framework\TestCase;
use Throwable;

final class AccountingJournalIntegrationTest extends TestCase
{
    private static BaseConnection $db;

    private const TENANT = [
        'organization_id' => 2,
        'organization_unit_id' => 3,
    ];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $testDatabase = trim((string) getenv('ACN_ACCOUNTING_TEST_DB'));
        if (
            $testDatabase === ''
            || preg_match('/^[a-zA-Z0-9_]+$/', $testDatabase) !== 1
            || !preg_match('/_test$/i', $testDatabase)
        ) {
            throw new RuntimeException(
                'Accounting integration tests require ACN_ACCOUNTING_TEST_DB to name a dedicated MySQL database ending in _test. Never point these destructive tests at cakra_apps.'
            );
        }

        $databaseConfig = config('Database');
        $databaseConfig->apps['hostname'] = '127.0.0.1';
        $databaseConfig->apps['port'] = 3306;
        $databaseConfig->apps['database'] = $testDatabase;
        self::$db = Database::connect('apps');
        self::dropAccountingSchema();

        self::runMigration('2026-12-13-000002_CreateAccountingCore.php', 'Modules\Core\Database\Migrations\CreateAccountingCore');
        self::runMigration('2026-12-14-000001_CreateAccountTypes.php', 'Modules\Core\Database\Migrations\CreateAccountTypes');

        // Simulate an already-recorded legacy account type seed that predates
        // contra_revenue. The dedicated migration repairs it before COA
        // backfill; the backfill also has a defensive idempotent repair.
        self::$db->table('account_types')
            ->where('code', 'contra_revenue')
            ->delete();
        self::runMigration('2026-12-14-000002_AddContraRevenueAccountType.php', 'Modules\Core\Database\Migrations\AddContraRevenueAccountType');
        self::runMigration('2026-12-14-000003_AddAccountTypeIdToChartOfAccounts.php', 'Modules\Core\Database\Migrations\AddAccountTypeIdToChartOfAccounts');

        // Simulate an existing installation where the master table and legacy
        // COA column have different utf8mb4 collations.
        self::$db->query(
            'ALTER TABLE account_types
             MODIFY code VARCHAR(30)
             CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL'
        );
        self::$db->table('chart_of_accounts')->insert([
            'organization_id' => 2,
            'code' => 'LEGACY-ASSET',
            'name' => 'Legacy asset',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'is_system' => 0,
            'allow_posting' => 1,
            'is_active' => 1,
        ]);

        self::runMigration('2026-12-14-000004_BackfillAccountTypeIdOnChartOfAccounts.php', 'Modules\Core\Database\Migrations\BackfillAccountTypeIdOnChartOfAccounts');
        $legacy = self::$db->table('chart_of_accounts')
            ->select('account_type_id')
            ->where('organization_id', 2)
            ->where('code', 'LEGACY-ASSET')
            ->get()
            ->getRowArray();
        if (!$legacy || (int) $legacy['account_type_id'] < 1) {
            throw new RuntimeException('Legacy chart-of-accounts rows were not backfilled to account_type_id.');
        }

        self::runMigration('2026-12-14-000005_AddForeignKeyAccountTypeIdOnChartOfAccounts.php', 'Modules\Core\Database\Migrations\AddForeignKeyAccountTypeIdOnChartOfAccounts');
        self::runMigration('2026-12-14-000006_AddAccountingJournalImmutabilityGuards.php', 'Modules\Core\Database\Migrations\AddAccountingJournalImmutabilityGuards');
        self::runMigration('2026-12-14-000007_EnforceChartOfAccountsTypeConsistency.php', 'Modules\Core\Database\Migrations\EnforceChartOfAccountsTypeConsistency');
        self::runMigration('2026-12-14-000008_HardenAccountingJournalAndAccountTypeGuards.php', 'Modules\Core\Database\Migrations\HardenAccountingJournalAndAccountTypeGuards');

        self::$db->query(
            "CREATE TABLE IF NOT EXISTS document_number_types (
                document_type VARCHAR(30) NOT NULL,
                prefix VARCHAR(10) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (document_type),
                UNIQUE KEY uq_document_number_prefix (prefix)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::$db->table('document_number_types')->insert([
            'document_type' => 'cash_transaction',
            'prefix' => 'CT',
            'is_active' => 1,
            'created_at' => '2026-12-14 12:00:00',
            'updated_at' => '2026-12-14 12:00:00',
        ]);
        self::runMigration('2026-12-14-000009_CreateCashTransferWorkflow.php', 'Modules\\Core\\Database\\Migrations\\CreateCashTransferWorkflow');
        self::runMigration('2026-12-14-000010_CorrectCashTransferDraftDefault.php', 'Modules\\Core\\Database\\Migrations\\CorrectCashTransferDraftDefault');
        self::runMigration('2026-12-15-000015_EnsureCashTransferDocumentNumberType.php', 'Modules\\Core\\Database\\Migrations\\EnsureCashTransferDocumentNumberType');
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::$db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
            'cash_transfers',
            'journal_lines',
            'journal_entries',
            'accounting_account_mappings',
            'chart_of_accounts',
            'accounting_periods',
        ] as $table) {
            self::$db->query('TRUNCATE TABLE ' . $table);
        }
        self::$db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    private static function runMigration(string $filename, string $class): void
    {
        $path = ROOTPATH . 'modules/Core/Database/Migrations/' . $filename;
        require_once $path;
        (new $class())->up();
    }

    private static function dropAccountingSchema(): void
    {
        foreach ([
            'trg_cash_transfers_guard_insert',
            'trg_cash_transfers_guard_delete',
            'trg_cash_transfers_guard_update',
            'trg_account_types_guard_delete',
            'trg_account_types_guard_update',
            'trg_coa_account_type_guard_update',
            'trg_coa_account_type_guard_insert',
            'trg_journal_lines_guard_delete',
            'trg_journal_lines_guard_update',
            'trg_journal_lines_guard_insert',
            'trg_journal_entries_no_posted_delete',
            'trg_journal_entries_guard_update',
            'trg_journal_entries_no_posted_insert',
        ] as $trigger) {
            self::$db->query('DROP TRIGGER IF EXISTS ' . $trigger);
        }

        self::$db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
            'cash_transfers',
            'document_number_types',
            'journal_lines',
            'journal_entries',
            'accounting_periods',
            'accounting_account_mappings',
            'chart_of_accounts',
            'account_types',
        ] as $table) {
            self::$db->query('DROP TABLE IF EXISTS ' . $table);
        }
        self::$db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function inTransaction(callable $callback): mixed
    {
        self::$db->transBegin();
        try {
            $result = $callback();
            if (self::$db->transStatus() === false || !self::$db->transCommit()) {
                throw new \RuntimeException('Integration test transaction failed.');
            }
            return $result;
        } catch (Throwable $e) {
            self::$db->transRollback();
            throw $e;
        }
    }

    private function service(): AccountingService
    {
        return new AccountingService(self::$db);
    }

    private function assertDatabaseFailure(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            self::assertNotSame('', $e->getMessage());
            return;
        }

        self::fail('Expected the database guard to reject the operation.');
    }

    public function testPostingIsBalancedIdempotentAndRejectsChangedPayload(): void
    {
        self::$db->query('DROP TABLE IF EXISTS expenses');
        self::$db->query("CREATE TABLE expenses (
            id BIGINT UNSIGNED PRIMARY KEY,
            expense_number VARCHAR(50) NOT NULL,
            amount DECIMAL(18,2) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");
        self::$db->table('expenses')->insert([
            'id' => 101,
            'expense_number' => 'EXP-101',
            'amount' => '125000.00',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);

        $service = $this->service();

        $journalId = $this->inTransaction(fn () => $service->postExpense(
            101,
            'EXP-101',
            '2026-12-14',
            '125000.00',
            'cash',
            'Biaya operasional pengujian',
            1,
            self::TENANT
        ));

        $retryId = $this->inTransaction(fn () => $service->postExpense(
            101,
            'EXP-101',
            '2026-12-14',
            '125000.00',
            'cash',
            'Biaya operasional pengujian',
            1,
            self::TENANT
        ));

        self::assertSame($journalId, $retryId);

        $header = self::$db->table('journal_entries')->where('id', $journalId)->get()->getRowArray();
        $lines = self::$db->table('journal_lines')->where('journal_entry_id', $journalId)->get()->getResultArray();

        self::assertSame('posted', $header['status']);
        self::assertCount(2, $lines);
        self::assertSame('125000.00', number_format((float) $header['total_debit'], 2, '.', ''));
        self::assertSame('125000.00', number_format((float) $header['total_credit'], 2, '.', ''));

        $source = self::$db->table('expenses')->where('id', 101)->get()->getRowArray();
        self::assertSame(
            number_format((float) $source['amount'], 2, '.', ''),
            number_format((float) $header['total_debit'], 2, '.', ''),
            'Journal debit total must reconcile to the source expense amount.'
        );

        $reconciliation = $service->getReconciliation('2026-12-14', '2026-12-14', self::TENANT);
        self::assertTrue($reconciliation['summary']['is_reconciled']);
        self::assertSame([], $reconciliation['exceptions']);
        self::assertSame(1, (int) $reconciliation['summary']['journal_count']);

        $this->expectException(\Modules\Core\Exceptions\DomainException::class);
        $this->inTransaction(fn () => $service->postExpense(
            101,
            'EXP-101',
            '2026-12-14',
            '130000.00',
            'cash',
            'Payload berbeda',
            1,
            self::TENANT
        ));
    }

    public function testNonStockPurchaseInvoicePostsExpenseInputTaxAndPayableWithoutInventoryOrGrni(): void
    {
        $service = $this->service();
        $service->ensureDefaultSetup(self::TENANT);

        $expense = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '6100')
            ->get()->getRowArray();
        $inventory = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '1200')
            ->get()->getRowArray();
        $grni = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '2110')
            ->get()->getRowArray();
        $inputTax = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '1300')
            ->get()->getRowArray();
        $payable = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '2100')
            ->get()->getRowArray();

        self::assertNotEmpty($expense);
        self::assertNotEmpty($inventory);
        self::assertNotEmpty($grni);
        self::assertNotEmpty($inputTax);
        self::assertNotEmpty($payable);

        $journalId = $this->inTransaction(fn () => $service->postExpensePurchaseInvoice(
            8801,
            'PI-EXPENSE-8801',
            '2026-12-22',
            99,
            [[
                'account_id' => (int) $expense['id'],
                'description' => 'Biaya internet kantor',
                'subtotal' => '100000.00',
            ]],
            '100000.00',
            '11000.00',
            '111000.00',
            1,
            self::TENANT
        ));

        $journal = self::$db->table('journal_entries')->where('id', $journalId)->get()->getRowArray();
        $lines = self::$db->table('journal_lines')->where('journal_entry_id', $journalId)->get()->getResultArray();
        self::assertSame('posted', $journal['status']);
        self::assertSame('111000.00', number_format((float) $journal['total_debit'], 2, '.', ''));
        self::assertSame('111000.00', number_format((float) $journal['total_credit'], 2, '.', ''));

        $byAccount = [];
        foreach ($lines as $line) {
            $byAccount[(int) $line['account_id']] = $line;
        }
        self::assertSame('100000.00', number_format((float) $byAccount[(int) $expense['id']]['debit'], 2, '.', ''));
        self::assertSame('11000.00', number_format((float) $byAccount[(int) $inputTax['id']]['debit'], 2, '.', ''));
        self::assertSame('111000.00', number_format((float) $byAccount[(int) $payable['id']]['credit'], 2, '.', ''));
        self::assertArrayNotHasKey((int) $inventory['id'], $byAccount, 'Non-stock invoice must not debit inventory.');
        self::assertArrayNotHasKey((int) $grni['id'], $byAccount, 'Non-stock invoice must not clear GRNI.');
    }

    public function testNonStockPurchaseInvoiceRejectsNonExpenseAccounts(): void
    {
        $service = $this->service();
        $service->ensureDefaultSetup(self::TENANT);
        $revenue = self::$db->table('chart_of_accounts')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '4000')
            ->get()->getRowArray();
        self::assertNotEmpty($revenue);

        $this->expectException(\Modules\Core\Exceptions\DomainException::class);
        $this->inTransaction(fn () => $service->postExpensePurchaseInvoice(
            8802,
            'PI-EXPENSE-8802',
            '2026-12-22',
            99,
            [[
                'account_id' => (int) $revenue['id'],
                'description' => 'Invalid revenue account',
                'subtotal' => '100.00',
            ]],
            '100.00',
            '0.00',
            '100.00',
            1,
            self::TENANT
        ));
    }

    public function testNonStockPurchaseInvoiceMigrationSupportsExpenseLinesWithoutProductUnit(): void
    {
        self::$db->query('DROP TABLE IF EXISTS purchase_invoice_items');
        self::$db->query('DROP TABLE IF EXISTS purchase_invoices');
        self::$db->query("CREATE TABLE purchase_invoices (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source_type ENUM('purchase_order','direct') NOT NULL DEFAULT 'purchase_order'
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE purchase_invoice_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            purchase_invoice_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");

        self::runMigration(
            '2026-12-22-000001_AddNonStockPurchaseInvoiceLines.php',
            'Modules\\Core\\Database\\Migrations\\AddNonStockPurchaseInvoiceLines'
        );

        self::$db->table('purchase_invoices')->insert(['source_type' => 'expense']);
        $invoiceId = (int) self::$db->insertID();
        self::$db->table('purchase_invoice_items')->insert([
            'purchase_invoice_id' => $invoiceId,
            'line_type' => 'expense',
            'account_id' => 6100,
            'description' => 'Biaya internet',
            'product_id' => null,
            'unit_id' => null,
        ]);
        self::$db->table('purchase_invoice_items')->insert([
            'purchase_invoice_id' => $invoiceId,
            'line_type' => 'inventory',
            'account_id' => null,
            'product_id' => 25,
            'unit_id' => 3,
        ]);

        self::assertSame(2, self::$db->table('purchase_invoice_items')->where('purchase_invoice_id', $invoiceId)->countAllResults());
        $this->assertDatabaseFailure(fn () => self::$db->table('purchase_invoice_items')->insert([
            'purchase_invoice_id' => $invoiceId,
            'line_type' => 'expense',
            'account_id' => null,
            'description' => 'Invalid expense',
            'product_id' => null,
            'unit_id' => null,
        ]));
    }

    public function testConcurrentPostingOfTheSameSourceReturnsOneJournal(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is unavailable in this PHP runtime.');
        }

        $service = $this->service();
        $this->inTransaction(fn () => $service->postExpense(
            105,
            'EXP-105',
            '2026-12-14',
            '100.00',
            'cash',
            'Prepare accounting period lock',
            1,
            self::TENANT
        ));

        self::$db->transBegin();
        $parentJournalId = $service->postExpense(
            106,
            'EXP-106',
            '2026-12-14',
            '500.00',
            'cash',
            'Concurrent idempotency test',
            1,
            self::TENANT
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open(
            [PHP_BINARY, ROOTPATH . 'tests/Support/AccountingRaceWorker.php'],
            $descriptors,
            $pipes,
            ROOTPATH
        );

        if (!is_resource($process)) {
            self::$db->transRollback();
            self::fail('Could not start concurrent accounting worker.');
        }

        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 10);
        $ready = trim((string) fgets($pipes[1]));
        if ($ready !== 'READY') {
            self::$db->transRollback();
            $errorOutput = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            self::fail('Worker did not establish its pre-commit snapshot. ' . $errorOutput);
        }

        // The worker has observed no journal and now contends on the period
        // lock held by this transaction.
        usleep(300000);
        $committed = self::$db->transCommit();

        $resultLine = trim((string) fgets($pipes[1]));
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertTrue($committed, 'Parent posting transaction did not commit.');

        self::assertSame(0, $exitCode, 'Worker failed: ' . $resultLine . ' ' . $errorOutput);
        self::assertStringStartsWith('ID=', $resultLine, $errorOutput);
        $workerJournalId = (int) substr($resultLine, 3);

        self::assertSame($parentJournalId, $workerJournalId);
        self::assertSame(1, self::$db->table('journal_entries')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('organization_unit_id', self::TENANT['organization_unit_id'])
            ->where('source_type', 'expense')
            ->where('source_id', 106)
            ->where('journal_code', 'expense_post')
            ->countAllResults());
    }

    public function testCashTransferMigrationRegistersSourceAndDocumentNumber(): void
    {
        $table = self::$db->query(
            "SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'cash_transfers'"
        )->getRowArray();
        self::assertSame(1, (int) ($table['total'] ?? 0));

        $numberType = self::$db->table('document_number_types')
            ->where('document_type', 'cash_transfer')
            ->get()->getRowArray();
        self::assertNotEmpty($numberType);
        self::assertSame('CFT', $numberType['prefix']);

        $statusColumn = self::$db->query(
            "SELECT COLUMN_DEFAULT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'cash_transfers'
               AND COLUMN_NAME = 'status'"
        )->getRowArray();
        self::assertSame('draft', $statusColumn['COLUMN_DEFAULT']);

        self::$db->table('cash_transfers')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'transfer_number' => 'CT-DEFAULT-001',
            'transfer_date' => '2026-12-14',
            'from_payment_method' => 'cash',
            'to_payment_method' => 'transfer',
            'amount' => '10.00',
            'created_by' => 1,
            'created_at' => '2026-12-14 12:00:00',
        ]);
        self::assertSame('draft', self::$db->table('cash_transfers')
            ->where('transfer_number', 'CT-DEFAULT-001')
            ->get()->getRowArray()['status']);
    }

    public function testPostedCashTransferSourceIsImmutable(): void
    {
        self::$db->table('cash_transfers')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'transfer_number' => 'CT-IMMUTABLE-001',
            'transfer_date' => '2026-12-14',
            'from_payment_method' => 'cash',
            'to_payment_method' => 'transfer',
            'amount' => '100.00',
            'fee_amount' => '0.00',
            'status' => 'draft',
            'posted_at' => null,
            'posted_by' => null,
            'created_by' => 1,
            'created_at' => '2026-12-14 12:00:00',
        ]);
        $transferId = (int) self::$db->insertID();
        self::assertGreaterThan(0, $transferId);

        $this->assertDatabaseFailure(fn () => self::$db->table('cash_transfers')
            ->where('id', $transferId)
            ->update([
                'status' => 'posted',
                'posted_at' => '2026-12-14 12:01:00',
                'posted_by' => 1,
            ]));

        $journalId = $this->inTransaction(fn () => $this->service()->postCashTransfer(
            $transferId,
            'CT-IMMUTABLE-001',
            '2026-12-14',
            'cash',
            'transfer',
            '100.00',
            '0.00',
            null,
            1,
            self::TENANT
        ));
        self::assertGreaterThan(0, $journalId);

        self::$db->table('cash_transfers')
            ->where('id', $transferId)
            ->update([
                'status' => 'posted',
                'posted_at' => '2026-12-14 12:02:00',
                'posted_by' => 1,
            ]);
        self::assertSame(1, self::$db->affectedRows());

        $this->assertDatabaseFailure(fn () => self::$db->table('cash_transfers')
            ->where('id', $transferId)
            ->update(['notes' => 'Tidak boleh diubah']));

        $this->assertDatabaseFailure(fn () => self::$db->table('cash_transfers')
            ->where('id', $transferId)
            ->delete());
    }

    public function testCashTransferPostsBalancedMovementAndFee(): void
    {
        $journalId = $this->inTransaction(fn () => $this->service()->postCashTransfer(
            901,
            'CT-TEST-901',
            '2026-12-14',
            'cash',
            'transfer',
            '500.00',
            '2.50',
            'cash',
            1,
            self::TENANT
        ));

        $header = self::$db->table('journal_entries')
            ->where('id', $journalId)
            ->get()->getRowArray();
        $lines = self::$db->table('journal_lines')
            ->where('journal_entry_id', $journalId)
            ->orderBy('line_number', 'ASC')
            ->get()->getResultArray();

        self::assertSame('posted', $header['status']);
        self::assertCount(4, $lines);
        self::assertSame('502.50', number_format((float) $header['total_debit'], 2, '.', ''));
        self::assertSame('502.50', number_format((float) $header['total_credit'], 2, '.', ''));
        self::assertEqualsWithDelta(
            502.50,
            array_sum(array_map(static fn (array $line): float => (float) $line['debit'], $lines)),
            0.001
        );
        self::assertEqualsWithDelta(
            502.50,
            array_sum(array_map(static fn (array $line): float => (float) $line['credit'], $lines)),
            0.001
        );
    }

    public function testDraftJournalLinesRemainEditableUntilPosting(): void
    {
        $service = $this->service();
        $service->ensureDefaultSetup(self::TENANT);

        self::$db->table('accounting_periods')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'period_year' => 2026,
            'period_month' => 12,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
            'created_at' => '2026-12-14 12:00:00',
            'updated_at' => '2026-12-14 12:00:00',
        ]);
        $periodId = (int) self::$db->insertID();
        self::assertGreaterThan(0, $periodId);

        $accounts = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('is_active', 1)
            ->where('allow_posting', 1)
            ->orderBy('id', 'ASC')
            ->limit(2)
            ->get()->getResultArray();
        self::assertCount(2, $accounts, 'Two active posting accounts are required.');

        self::$db->table('journal_entries')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'journal_number' => 'DRAFT-EDIT-001',
            'journal_date' => '2026-12-14',
            'period_id' => $periodId,
            'description' => 'Draft journal guard test',
            'source_type' => 'integration_test',
            'source_id' => 9001,
            'source_number' => 'DRAFT-EDIT-001',
            'journal_code' => 'draft_edit_test',
            'status' => 'draft',
            'total_debit' => '0.00',
            'total_credit' => '0.00',
            'posted_at' => '2026-12-14 12:00:00',
            'posted_by' => 1,
            'created_at' => '2026-12-14 12:00:00',
            'created_by' => 1,
        ]);
        $journalId = (int) self::$db->insertID();
        self::assertGreaterThan(0, $journalId);

        self::$db->table('journal_lines')->insertBatch([
            [
                'journal_entry_id' => $journalId,
                'organization_id' => self::TENANT['organization_id'],
                'organization_unit_id' => self::TENANT['organization_unit_id'],
                'line_number' => 1,
                'account_id' => (int) $accounts[0]['id'],
                'description' => 'Draft debit',
                'debit' => '10.00',
                'credit' => '0.00',
                'created_at' => '2026-12-14 12:00:00',
            ],
            [
                'journal_entry_id' => $journalId,
                'organization_id' => self::TENANT['organization_id'],
                'organization_unit_id' => self::TENANT['organization_unit_id'],
                'line_number' => 2,
                'account_id' => (int) $accounts[1]['id'],
                'description' => 'Draft credit',
                'debit' => '0.00',
                'credit' => '10.00',
                'created_at' => '2026-12-14 12:00:00',
            ],
        ]);

        $lines = self::$db->table('journal_lines')
            ->select('id, line_number')
            ->where('journal_entry_id', $journalId)
            ->orderBy('line_number', 'ASC')
            ->get()->getResultArray();
        self::assertCount(2, $lines);

        self::$db->table('journal_lines')
            ->where('id', (int) $lines[0]['id'])
            ->update(['debit' => '12.00']);
        self::assertSame(1, self::$db->affectedRows());

        self::$db->table('journal_lines')
            ->where('id', (int) $lines[1]['id'])
            ->delete();
        self::assertSame(1, self::$db->affectedRows());

        self::assertSame(
            1,
            self::$db->table('journal_lines')
                ->where('journal_entry_id', $journalId)
                ->countAllResults()
        );
    }

    public function testPostedJournalAndItsLinesAreImmutable(): void
    {
        $journalId = $this->inTransaction(fn () => $this->service()->postExpense(
            102,
            'EXP-102',
            '2026-12-14',
            '50000.00',
            'cash',
            'Tes immutability',
            1,
            self::TENANT
        ));

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_entries')
            ->where('id', $journalId)
            ->update(['description' => 'Tidak boleh diubah']));

        $existingLine = self::$db->table('journal_lines')
            ->select('id, account_id')
            ->where('journal_entry_id', $journalId)
            ->get()->getRowArray();
        $lineId = (int) $existingLine['id'];

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_lines')->insert([
            'journal_entry_id' => $journalId,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'line_number' => 999,
            'account_id' => (int) $existingLine['account_id'],
            'debit' => '0.01',
            'credit' => '0.00',
            'description' => 'Tidak boleh menambah baris ke jurnal posted',
        ]));

        $period = self::$db->table('journal_entries')
            ->select('period_id, journal_date')
            ->where('id', $journalId)
            ->get()->getRowArray();

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_entries')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'journal_number' => 'BAD-POSTED-INSERT',
            'journal_date' => $period['journal_date'],
            'period_id' => (int) $period['period_id'],
            'description' => 'Direct posted insert must fail',
            'source_type' => 'expense',
            'source_id' => 999,
            'source_number' => 'EXP-999',
            'journal_code' => 'expense_post',
            'total_debit' => '1.00',
            'total_credit' => '1.00',
            'status' => 'posted',
            'posted_at' => date('Y-m-d H:i:s'),
            'posted_by' => 1,
            'created_by' => 1,
        ]));

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_lines')
            ->where('id', $lineId)
            ->update(['debit' => 1]));

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_lines')
            ->where('id', $lineId)
            ->delete());

        $this->assertDatabaseFailure(fn () => self::$db->table('journal_entries')
            ->where('id', $journalId)
            ->delete());
    }

    public function testAccountTypeMasterRejectsInvalidNormalBalanceAndMapping(): void
    {
        $service = $this->service();
        $service->ensureDefaultSetup(self::TENANT);

        try {
            $service->createAccount([
                'code' => 'BAD-ASSET',
                'name' => 'Aset dengan saldo kredit',
                'account_type' => 'asset',
                'normal_balance' => 'credit',
            ], self::TENANT);
            self::fail('Asset-credit account must be rejected.');
        } catch (\Modules\Core\Exceptions\DomainException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        $revenue = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '4000')
            ->get()->getRowArray();

        try {
            $service->updateAccountMapping('inventory_asset', (int) $revenue['id'], false, self::TENANT);
            self::fail('Revenue account must not be accepted for inventory_asset.');
        } catch (\Modules\Core\Exceptions\DomainException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        $assetType = self::$db->table('account_types')
            ->select('id')
            ->where('code', 'asset')
            ->get()->getRowArray();

        $this->assertDatabaseFailure(fn () => self::$db->table('chart_of_accounts')->insert([
            'organization_id' => self::TENANT['organization_id'],
            'code' => 'BAD-DB',
            'name' => 'Invalid direct SQL account',
            'account_type' => 'asset',
            'account_type_id' => (int) $assetType['id'],
            'normal_balance' => 'credit',
            'is_system' => 0,
            'allow_posting' => 1,
            'is_active' => 1,
        ]));
    }

    public function testReferencedAccountTypeMasterCannotBeChangedOrDeleted(): void
    {
        $service = $this->service();
        $service->ensureDefaultSetup(self::TENANT);

        $asset = self::$db->table('account_types')
            ->select('id, code, normal_balance')
            ->where('code', 'asset')
            ->get()->getRowArray();

        self::assertNotEmpty($asset);

        $this->assertDatabaseFailure(fn () => self::$db->table('account_types')
            ->where('id', (int) $asset['id'])
            ->update(['normal_balance' => 'credit']));

        $this->assertDatabaseFailure(fn () => self::$db->table('account_types')
            ->where('id', (int) $asset['id'])
            ->update(['code' => 'asset_changed']));

        $this->assertDatabaseFailure(fn () => self::$db->table('account_types')
            ->where('id', (int) $asset['id'])
            ->update(['is_active' => 0]));

        $this->assertDatabaseFailure(fn () => self::$db->table('account_types')
            ->where('id', (int) $asset['id'])
            ->delete());
    }

    public function testTrialBalanceMatchesGeneralLedgerAndTenantScope(): void
    {
        $this->inTransaction(fn () => $this->service()->postExpense(
            103,
            'EXP-103',
            '2026-12-14',
            '75000.00',
            'cash',
            'Tes laporan akuntansi',
            1,
            self::TENANT
        ));

        $service = $this->service();
        $trialBalance = $service->getTrialBalance('2026-12-01', '2026-12-31', self::TENANT);
        $periodDebit = array_sum(array_map(static fn (array $row): float => (float) $row['period_debit'], $trialBalance));
        $periodCredit = array_sum(array_map(static fn (array $row): float => (float) $row['period_credit'], $trialBalance));

        self::assertEqualsWithDelta(75000.0, $periodDebit, 0.01);
        self::assertEqualsWithDelta(75000.0, $periodCredit, 0.01);

        $cash = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '1010')
            ->get()->getRowArray();

        $ledger = $service->getGeneralLedger(
            (int) $cash['id'],
            '2026-12-01',
            '2026-12-31',
            self::TENANT
        );

        self::assertEqualsWithDelta(-75000.0, (float) $ledger['closing_balance'], 0.01);
        self::assertCount(1, $ledger['items']);

        $otherTenant = ['organization_id' => 9, 'organization_unit_id' => 9];
        self::assertSame([], $service->getTrialBalance('2026-12-01', '2026-12-31', $otherTenant));
    }

    public function testClosedPeriodRejectsNewJournal(): void
    {
        $service = $this->service();
        $this->inTransaction(fn () => $service->postExpense(
            104,
            'EXP-104',
            '2026-12-14',
            '25000.00',
            'cash',
            'Tes periode tertutup',
            1,
            self::TENANT
        ));

        $closed = $service->closePeriod(2026, 12, 1, self::TENANT);
        self::assertSame('closed', $closed['status']);

        $this->expectException(\Modules\Core\Exceptions\DomainException::class);
        $this->inTransaction(fn () => $service->postExpense(
            105,
            'EXP-105',
            '2026-12-14',
            '10000.00',
            'cash',
            'Harus ditolak',
            1,
            self::TENANT
        ));
    }

    public function testSalesBackfillDoesNotDoubleCountLaterSettlementsAsPosCash(): void
    {
        foreach (['sales', 'sale_items', 'cash_transactions', 'customer_payments'] as $table) {
            self::$db->query('DROP TABLE IF EXISTS ' . $table);
        }

        self::$db->query("CREATE TABLE sales (
            id BIGINT UNSIGNED PRIMARY KEY,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            sale_number VARCHAR(50) NOT NULL,
            sale_date DATE NOT NULL,
            customer_id BIGINT UNSIGNED NULL,
            total_amount DECIMAL(18,2) NOT NULL,
            tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            payment_method VARCHAR(40) NULL,
            status VARCHAR(20) NOT NULL
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE sale_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sale_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            quantity DECIMAL(18,3) NOT NULL,
            unit_cost DECIMAL(18,6) NOT NULL
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE cash_transactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            reference_type VARCHAR(40) NOT NULL,
            reference_id BIGINT UNSIGNED NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(18,2) NOT NULL
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE customer_payments (
            id BIGINT UNSIGNED PRIMARY KEY,
            payment_number VARCHAR(50) NOT NULL,
            payment_date DATE NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            sale_id BIGINT UNSIGNED NULL,
            distribution_order_id BIGINT UNSIGNED NULL,
            amount DECIMAL(18,2) NOT NULL,
            payment_method VARCHAR(40) NOT NULL,
            notes VARCHAR(255) NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");

        self::$db->query("CREATE TABLE distribution_orders (
            id BIGINT UNSIGNED PRIMARY KEY,
            customer_id BIGINT UNSIGNED NOT NULL,
            subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
            discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE deliveries (
            id BIGINT UNSIGNED PRIMARY KEY,
            delivery_number VARCHAR(50) NOT NULL,
            delivery_date DATE NOT NULL,
            distribution_order_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");
        self::$db->query("CREATE TABLE sales_returns (
            id BIGINT UNSIGNED PRIMARY KEY,
            return_number VARCHAR(50) NOT NULL,
            return_date DATE NOT NULL,
            delivery_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL
        ) ENGINE=InnoDB");

        self::$db->table('sales')->insert([
            'id' => 401,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'sale_number' => 'POS-401',
            'sale_date' => '2026-12-14',
            'customer_id' => 44,
            'total_amount' => '100.00',
            'tax_amount' => '0.00',
            'paid_amount' => '70.00',
            'payment_method' => 'cash',
            'status' => 'posted',
        ]);
        self::$db->table('cash_transactions')->insert([
            'reference_type' => 'sale',
            'reference_id' => 401,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'amount' => '20.00',
        ]);
        self::$db->table('customer_payments')->insert([
            'id' => 501,
            'payment_number' => 'CP-501',
            'payment_date' => '2026-12-14',
            'customer_id' => 44,
            'sale_id' => 401,
            'distribution_order_id' => null,
            'amount' => '20.00',
            'payment_method' => 'cash',
            'notes' => 'Pembayaran POS POS-401',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('customer_payments')->insert([
            'id' => 503,
            'payment_number' => 'CP-503',
            'payment_date' => '2026-12-14',
            'customer_id' => 44,
            'sale_id' => null,
            'distribution_order_id' => 700,
            'amount' => '30.00',
            'payment_method' => 'cash',
            'notes' => 'Uang muka pesanan distribusi',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('customer_payments')->insert([
            'id' => 502,
            'payment_number' => 'CP-502',
            'payment_date' => '2026-12-14',
            'customer_id' => 44,
            'sale_id' => 401,
            'distribution_order_id' => null,
            'amount' => '50.00',
            'payment_method' => 'cash',
            'notes' => 'Pelunasan susulan',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);

        $summary = $this->inTransaction(fn () => $this->service()->backfillSalesCycle(1, self::TENANT));

        self::assertSame(1, $summary['sales_posted']);
        self::assertSame(2, $summary['customer_payments_posted']);
        self::assertSame([], $summary['errors']);

        $saleJournal = self::$db->table('journal_entries')
            ->where('source_type', 'sale')
            ->where('source_id', 401)
            ->where('journal_code', 'sale_post')
            ->get()->getRowArray();
        self::assertEqualsWithDelta(100.0, (float) $saleJournal['total_debit'], 0.01);

        $cashAccount = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '1010')
            ->get()->getRowArray();
        $cashDebit = self::$db->table('journal_lines')
            ->selectSum('debit', 'total')
            ->where('account_id', (int) $cashAccount['id'])
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('organization_unit_id', self::TENANT['organization_unit_id'])
            ->get()->getRowArray();

        self::assertEqualsWithDelta(100.0, (float) $cashDebit['total'], 0.01);

        $advanceAccount = self::$db->table('chart_of_accounts')
            ->select('id')->where('organization_id', self::TENANT['organization_id'])->where('code', '2300')->get()->getRowArray();
        $advanceCredit = self::$db->table('journal_lines')
            ->selectSum('credit', 'total')
            ->where('account_id', (int) $advanceAccount['id'])
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('organization_unit_id', self::TENANT['organization_unit_id'])
            ->get()->getRowArray();
        self::assertEqualsWithDelta(30.0, (float) $advanceCredit['total'], 0.01);

        $retrySummary = $this->service()->backfillSalesCycle(1, self::TENANT);
        self::assertSame([], $retrySummary['errors']);
        self::assertSame(3, $retrySummary['skipped']);
        self::assertSame(0, $retrySummary['sales_posted']);
        self::assertSame(0, $retrySummary['customer_payments_posted']);
    }

    public function testPurchaseBackfillReclassifiesOnlySupplierAdvanceAllocationDelta(): void
    {
        $schemas = [
            'goods_receipts' => "CREATE TABLE goods_receipts (id BIGINT UNSIGNED PRIMARY KEY, receipt_number VARCHAR(50), received_date DATE, organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED, status VARCHAR(20)) ENGINE=InnoDB",
            'goods_receipt_items' => "CREATE TABLE goods_receipt_items (id BIGINT UNSIGNED PRIMARY KEY, goods_receipt_id BIGINT UNSIGNED, product_id BIGINT UNSIGNED, quantity_received DECIMAL(18,3), unit_cost DECIMAL(18,6), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'purchase_invoices' => "CREATE TABLE purchase_invoices (id BIGINT UNSIGNED PRIMARY KEY, invoice_number VARCHAR(50), invoice_date DATE, supplier_id BIGINT UNSIGNED, subtotal DECIMAL(18,2), discount_amount DECIMAL(18,2), tax_amount DECIMAL(18,2), other_charges DECIMAL(18,2), total_amount DECIMAL(18,2), status VARCHAR(20), posted_at DATETIME NULL, organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'purchase_invoice_items' => "CREATE TABLE purchase_invoice_items (id BIGINT UNSIGNED PRIMARY KEY, purchase_invoice_id BIGINT UNSIGNED, tax_amount DECIMAL(18,2), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'supplier_payments' => "CREATE TABLE supplier_payments (id BIGINT UNSIGNED PRIMARY KEY, payment_number VARCHAR(50), payment_date DATE, supplier_id BIGINT UNSIGNED, amount DECIMAL(18,2), payment_method VARCHAR(40), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'supplier_payment_allocations' => "CREATE TABLE supplier_payment_allocations (id BIGINT UNSIGNED PRIMARY KEY, supplier_payment_id BIGINT UNSIGNED, purchase_invoice_id BIGINT UNSIGNED, allocated_amount DECIMAL(18,2), allocation_date DATE, organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'purchase_returns' => "CREATE TABLE purchase_returns (id BIGINT UNSIGNED PRIMARY KEY, return_number VARCHAR(50), return_date DATE, supplier_id BIGINT UNSIGNED, total_amount DECIMAL(18,2), status VARCHAR(20), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'stock_opnames' => "CREATE TABLE stock_opnames (id BIGINT UNSIGNED PRIMARY KEY, opname_number VARCHAR(50), opname_date DATE, status VARCHAR(20), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
            'stock_movements' => "CREATE TABLE stock_movements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reference_type VARCHAR(40), reference_id BIGINT UNSIGNED, movement_type VARCHAR(20), quantity_in DECIMAL(18,3), quantity_out DECIMAL(18,3), unit_cost DECIMAL(18,6), organization_id BIGINT UNSIGNED, organization_unit_id BIGINT UNSIGNED) ENGINE=InnoDB",
        ];

        foreach ($schemas as $table => $sql) {
            self::$db->query('DROP TABLE IF EXISTS ' . $table);
            self::$db->query($sql);
        }

        $service = $this->service();
        $this->inTransaction(fn () => $service->postSupplierPaymentSplit(
            701,
            'SP-701',
            '2026-12-14',
            77,
            '20.00',
            '80.00',
            'cash',
            1,
            self::TENANT
        ));

        self::$db->table('supplier_payments')->insert([
            'id' => 701,
            'payment_number' => 'SP-701',
            'payment_date' => '2026-12-14',
            'supplier_id' => 77,
            'amount' => '100.00',
            'payment_method' => 'cash',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('supplier_payment_allocations')->insert([
            'id' => 801,
            'supplier_payment_id' => 701,
            'purchase_invoice_id' => 901,
            'allocated_amount' => '50.00',
            'allocation_date' => '2026-12-14',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);

        $summary = $service->backfillPurchaseCycle(1, self::TENANT);

        self::assertSame(1, $summary['supplier_payment_allocations_posted']);
        self::assertSame([], $summary['errors']);

        $ap = self::$db->table('chart_of_accounts')
            ->select('id')->where('organization_id', self::TENANT['organization_id'])->where('code', '2100')->get()->getRowArray();
        $advance = self::$db->table('chart_of_accounts')
            ->select('id')->where('organization_id', self::TENANT['organization_id'])->where('code', '2120')->get()->getRowArray();

        $apDebit = self::$db->query(
            "SELECT COALESCE(SUM(jl.debit), 0) AS total
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE je.organization_id = ? AND je.organization_unit_id = ?
               AND jl.account_id = ? AND je.status = 'posted'",
            [self::TENANT['organization_id'], self::TENANT['organization_unit_id'], (int) $ap['id']]
        )->getRowArray();
        $advanceCredit = self::$db->query(
            "SELECT COALESCE(SUM(jl.credit), 0) AS total
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE je.organization_id = ? AND je.organization_unit_id = ?
               AND jl.account_id = ? AND je.status = 'posted'",
            [self::TENANT['organization_id'], self::TENANT['organization_unit_id'], (int) $advance['id']]
        )->getRowArray();

        self::assertEqualsWithDelta(50.0, (float) $apDebit['total'], 0.01);
        self::assertEqualsWithDelta(30.0, (float) $advanceCredit['total'], 0.01);

        $retrySummary = $service->backfillPurchaseCycle(1, self::TENANT);
        self::assertSame([], $retrySummary['errors']);
        self::assertSame(2, $retrySummary['skipped']);
        self::assertSame(1, self::$db->table('journal_entries')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('organization_unit_id', self::TENANT['organization_unit_id'])
            ->where('source_type', 'supplier_payment_allocation_backfill')
            ->where('source_id', 701)
            ->countAllResults());
    }

    public function testPurchaseInvoiceReversalIsBalancedAndLinked(): void
    {
        $service = $this->service();
        $originalId = $this->inTransaction(fn () => $service->postPurchaseInvoice(
            201,
            'INV-201',
            date('Y-m-d'),
            77,
            '100000.00',
            '0.00',
            '0.00',
            '0.00',
            '100000.00',
            '100000.00',
            1,
            self::TENANT
        ));

        $reversalId = $this->inTransaction(fn () => $service->reversePurchaseInvoice(
            201,
            'INV-201',
            1,
            self::TENANT
        ));

        self::assertNotNull($reversalId);
        self::assertNotSame($originalId, $reversalId);

        $reversal = self::$db->table('journal_entries')->where('id', $reversalId)->get()->getRowArray();
        self::assertSame('posted', $reversal['status']);
        self::assertSame($originalId, (int) $reversal['reversed_from_id']);

        $totals = self::$db->query(
            'SELECT SUM(debit) AS debit_total, SUM(credit) AS credit_total
             FROM journal_lines WHERE journal_entry_id = ?',
            [$reversalId]
        )->getRowArray();

        self::assertEqualsWithDelta(100000.0, (float) $totals['debit_total'], 0.01);
        self::assertEqualsWithDelta(100000.0, (float) $totals['credit_total'], 0.01);
    }

    public function testPurchaseReturnAndStockAdjustmentProduceBalancedJournals(): void
    {
        $service = $this->service();

        $purchaseReturnId = $this->inTransaction(fn () => $service->postPurchaseReturn(
            301,
            'PR-301',
            '2026-12-14',
            77,
            '40000.00',
            1,
            self::TENANT
        ));

        $stockAdjustmentId = $this->inTransaction(fn () => $service->postStockAdjustment(
            302,
            'SO-302',
            '2026-12-14',
            '15000.00',
            '5000.00',
            1,
            self::TENANT
        ));

        $inventoryAdjustmentId = $this->inTransaction(fn () => $service->postInventoryAdjustment(
            304,
            'ADJ-304',
            '2026-12-14',
            '12000.00',
            '3000.00',
            1,
            self::TENANT
        ));

        self::assertSame(
            $inventoryAdjustmentId,
            $service->postInventoryAdjustment(
                304,
                'ADJ-304',
                '2026-12-14',
                '12000.00',
                '3000.00',
                1,
                self::TENANT
            )
        );

        $inventoryAdjustmentJournal = self::$db->table('journal_entries')
            ->where('id', $inventoryAdjustmentId)
            ->get()->getRowArray();
        self::assertSame('inventory_adjustment', $inventoryAdjustmentJournal['source_type']);
        self::assertSame('ADJ-304', $inventoryAdjustmentJournal['source_number']);

        foreach ([$purchaseReturnId, $stockAdjustmentId, $inventoryAdjustmentId] as $journalId) {
            $journal = self::$db->table('journal_entries')->where('id', $journalId)->get()->getRowArray();
            self::assertSame('posted', $journal['status']);
            self::assertEqualsWithDelta(
                (float) $journal['total_debit'],
                (float) $journal['total_credit'],
                0.01
            );
        }

        self::assertNull($service->postStockAdjustment(
            303,
            'SO-303',
            '2026-12-14',
            '0.00',
            '0.00',
            1,
            self::TENANT
        ));
    }
    public function testDistributionDeliveryAndSalesReturnPostBalancedLinkedJournals(): void
    {
        $service = $this->service();

        self::$db->query('DROP TABLE IF EXISTS customer_payment_allocations');
        self::$db->query('DROP TABLE IF EXISTS customer_payments');
        self::$db->query('DROP TABLE IF EXISTS deliveries');
        self::$db->query(
            'CREATE TABLE customer_payments (
                id BIGINT UNSIGNED PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE customer_payment_allocations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_payment_id BIGINT UNSIGNED NOT NULL,
                distribution_order_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                allocated_amount DECIMAL(18,2) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE deliveries (
                id BIGINT UNSIGNED PRIMARY KEY,
                distribution_order_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query('DROP TABLE IF EXISTS distribution_orders');
        self::$db->query(
            'CREATE TABLE distribution_orders (
                id BIGINT UNSIGNED PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->table('distribution_orders')->insert([
            'id' => 900,
            'customer_id' => 77,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('customer_payments')->insert([
            'id' => 700,
            'customer_id' => 77,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        $this->inTransaction(fn () => $service->postCustomerAdvance(
            700,
            'CP-700',
            '2026-12-14',
            77,
            '400.00',
            'cash',
            1,
            self::TENANT
        ));
        self::$db->table('customer_payment_allocations')->insert([
            'customer_payment_id' => 700,
            'distribution_order_id' => 900,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'allocated_amount' => '500.00',
        ]);
        $this->inTransaction(fn () => $service->postCustomerAdvance(
            700,
            'CP-700',
            '2026-12-14',
            77,
            '400.00',
            'cash',
            1,
            self::TENANT
        ));
        self::$db->table('deliveries')->insert([
            'id' => 501,
            'distribution_order_id' => 900,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);

        $deliveryJournalId = $this->inTransaction(fn () => $service->postDistributionDelivery(
            501,
            'DLV-2026-000501',
            '2026-12-14',
            77,
            900,
            '1000.00',
            '110.00',
            '600.00',
            1,
            self::TENANT
        ));

        $returnJournalId = $this->inTransaction(fn () => $service->postDistributionSalesReturn(
            601,
            'SR-601',
            '2026-12-14',
            501,
            77,
            '555.00',
            '300.00',
            1,
            self::TENANT
        ));

        $delivery = self::$db->table('journal_entries')->where('id', $deliveryJournalId)->get()->getRowArray();
        $return = self::$db->table('journal_entries')->where('id', $returnJournalId)->get()->getRowArray();

        self::assertSame('posted', $delivery['status']);
        self::assertSame('posted', $return['status']);
        self::assertSame($deliveryJournalId, (int) $return['reversed_from_id']);
        self::assertSame($returnJournalId, $this->inTransaction(fn () => $service->postDistributionSalesReturn(
            601,
            'SR-601',
            '2026-12-14',
            501,
            77,
            '555.00',
            '300.00',
            1,
            self::TENANT
        )));

        foreach ([$deliveryJournalId, $returnJournalId] as $journalId) {
            $totals = self::$db->query(
                'SELECT SUM(debit) AS debit_total, SUM(credit) AS credit_total
                   FROM journal_lines
                  WHERE journal_entry_id = ?',
                [$journalId]
            )->getRowArray();

            self::assertEqualsWithDelta(
                (float) $totals['debit_total'],
                (float) $totals['credit_total'],
                0.01
            );
        }

        self::assertEqualsWithDelta(855.00, (float) $return['total_debit'], 0.01);
        self::assertEqualsWithDelta(855.00, (float) $return['total_credit'], 0.01);

        $advanceAccount = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '2300')
            ->get()->getRowArray();
        $receivableAccount = self::$db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('code', '1100')
            ->get()->getRowArray();

        $deliveryAdvanceDebit = self::$db->table('journal_lines')
            ->selectSum('debit', 'total')
            ->where('journal_entry_id', $deliveryJournalId)
            ->where('account_id', (int) $advanceAccount['id'])
            ->get()->getRowArray();
        $returnAdvanceCredit = self::$db->table('journal_lines')
            ->selectSum('credit', 'total')
            ->where('journal_entry_id', $returnJournalId)
            ->where('account_id', (int) $advanceAccount['id'])
            ->get()->getRowArray();
        $deliveryReceivableDebit = self::$db->table('journal_lines')
            ->selectSum('debit', 'total')
            ->where('journal_entry_id', $deliveryJournalId)
            ->where('account_id', (int) $receivableAccount['id'])
            ->get()->getRowArray();
        $returnReceivableCredit = self::$db->table('journal_lines')
            ->selectSum('credit', 'total')
            ->where('journal_entry_id', $returnJournalId)
            ->where('account_id', (int) $receivableAccount['id'])
            ->get()->getRowArray();

        self::assertEqualsWithDelta(400.00, (float) $deliveryAdvanceDebit['total'], 0.01);
        self::assertEqualsWithDelta(200.00, (float) $returnAdvanceCredit['total'], 0.01);
        self::assertEqualsWithDelta(710.00, (float) $deliveryReceivableDebit['total'], 0.01);
        self::assertEqualsWithDelta(355.00, (float) $returnReceivableCredit['total'], 0.01);

        $this->expectException(\Modules\Core\Exceptions\DomainException::class);
        $this->inTransaction(fn () => $service->postDistributionSalesReturn(
            602,
            'SR-602',
            '2026-12-14',
            501,
            77,
            '556.00',
            '301.00',
            1,
            self::TENANT
        ));
    }

    public function testDistributionBackfillPostsInDependencyOrderAndRetriesSafely(): void
    {
        $service = $this->service();

        foreach ([
            'customer_payment_allocations',
            'customer_payments',
            'deliveries',
            'distribution_orders',
            'distribution_items',
            'delivery_items',
            'sales_returns',
            'sales_return_items',
            'stock_movements',
            'sales',
            'sale_items',
            'cash_transactions',
        ] as $table) {
            self::$db->query('DROP TABLE IF EXISTS ' . $table);
        }

        self::$db->query(
            'CREATE TABLE customer_payments (
                id BIGINT UNSIGNED PRIMARY KEY,
                payment_number VARCHAR(50) NOT NULL,
                payment_date DATE NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                sale_id BIGINT UNSIGNED NULL,
                distribution_order_id BIGINT UNSIGNED NULL,
                amount DECIMAL(18,2) NOT NULL,
                payment_method VARCHAR(40) NOT NULL,
                notes VARCHAR(255) NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE customer_payment_allocations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_payment_id BIGINT UNSIGNED NOT NULL,
                distribution_order_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                allocated_amount DECIMAL(18,2) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE distribution_orders (
                id BIGINT UNSIGNED PRIMARY KEY,
                customer_id BIGINT UNSIGNED NOT NULL,
                subtotal DECIMAL(18,2) NOT NULL,
                discount_amount DECIMAL(18,2) NOT NULL,
                tax_amount DECIMAL(18,2) NOT NULL,
                total_amount DECIMAL(18,2) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE distribution_items (
                id BIGINT UNSIGNED PRIMARY KEY,
                distribution_order_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                subtotal DECIMAL(18,2) NOT NULL,
                discount_amount DECIMAL(18,2) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE deliveries (
                id BIGINT UNSIGNED PRIMARY KEY,
                delivery_number VARCHAR(50) NOT NULL,
                delivery_date DATE NOT NULL,
                distribution_order_id BIGINT UNSIGNED NOT NULL,
                status VARCHAR(20) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE delivery_items (
                id BIGINT UNSIGNED PRIMARY KEY,
                delivery_id BIGINT UNSIGNED NOT NULL,
                distribution_item_id BIGINT UNSIGNED NOT NULL,
                quantity_dispatched DECIMAL(18,3) NOT NULL,
                unit_price DECIMAL(18,2) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE sales_returns (
                id BIGINT UNSIGNED PRIMARY KEY,
                return_number VARCHAR(50) NOT NULL,
                return_date DATE NOT NULL,
                delivery_id BIGINT UNSIGNED NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE sales_return_items (
                id BIGINT UNSIGNED PRIMARY KEY,
                sales_return_id BIGINT UNSIGNED NOT NULL,
                delivery_item_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_price DECIMAL(18,2) NOT NULL,
                subtotal DECIMAL(18,2) NOT NULL,
                restockable TINYINT(1) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE stock_movements (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                reference_type VARCHAR(40) NOT NULL,
                reference_id BIGINT UNSIGNED NOT NULL,
                movement_type VARCHAR(20) NOT NULL,
                quantity_in DECIMAL(18,3) NOT NULL DEFAULT 0,
                quantity_out DECIMAL(18,3) NOT NULL DEFAULT 0,
                unit_cost DECIMAL(18,6) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE sales (
                id BIGINT UNSIGNED PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sale_number VARCHAR(50) NOT NULL,
                sale_date DATE NOT NULL,
                customer_id BIGINT UNSIGNED NULL,
                total_amount DECIMAL(18,2) NOT NULL,
                tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                payment_method VARCHAR(40) NULL,
                status VARCHAR(20) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE sale_items (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                sale_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_cost DECIMAL(18,6) NOT NULL
            ) ENGINE=InnoDB'
        );
        self::$db->query(
            'CREATE TABLE cash_transactions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                reference_type VARCHAR(40) NOT NULL,
                reference_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                amount DECIMAL(18,2) NOT NULL
            ) ENGINE=InnoDB'
        );

        self::$db->table('customer_payments')->insert([
            'id' => 700,
            'payment_number' => 'CP-700',
            'payment_date' => '2026-12-14',
            'customer_id' => 77,
            'sale_id' => null,
            'distribution_order_id' => 900,
            'amount' => '400.00',
            'payment_method' => 'cash',
            'notes' => 'Uang muka Distribution',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('customer_payment_allocations')->insert([
            'customer_payment_id' => 700,
            'distribution_order_id' => 900,
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'allocated_amount' => '400.00',
        ]);
        self::$db->table('distribution_orders')->insert([
            'id' => 900,
            'customer_id' => 77,
            'subtotal' => '1000.00',
            'discount_amount' => '150.00',
            'tax_amount' => '93.50',
            'total_amount' => '1110.00',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('distribution_items')->insert([
            'id' => 701,
            'distribution_order_id' => 900,
            'quantity' => '10.000',
            'subtotal' => '900.00',
            'discount_amount' => '100.00',
        ]);
        self::$db->table('deliveries')->insert([
            'id' => 501,
            'delivery_number' => 'DLV-2026-000501',
            'delivery_date' => '2026-12-14',
            'distribution_order_id' => 900,
            'status' => 'posted',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('delivery_items')->insert([
            'id' => 801,
            'delivery_id' => 501,
            'distribution_item_id' => 701,
            'quantity_dispatched' => '5.000',
            'unit_price' => '100.00',
        ]);
        self::$db->table('sales_returns')->insert([
            'id' => 601,
            'return_number' => 'SR-601',
            'return_date' => '2026-12-14',
            'delivery_id' => 501,
            'customer_id' => 77,
            'total_amount' => '250.00',
            'status' => 'posted',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
        ]);
        self::$db->table('sales_return_items')->insert([
            'id' => 901,
            'sales_return_id' => 601,
            'delivery_item_id' => 801,
            'quantity' => '2.500',
            'unit_price' => '100.00',
            'subtotal' => '250.00',
            'restockable' => 1,
        ]);
        self::$db->table('stock_movements')->insertBatch([
            [
                'reference_type' => 'delivery',
                'reference_id' => 501,
                'movement_type' => 'out',
                'quantity_in' => '0.000',
                'quantity_out' => '5.000',
                'unit_cost' => '60.000000',
                'organization_id' => self::TENANT['organization_id'],
                'organization_unit_id' => self::TENANT['organization_unit_id'],
            ],
            [
                'reference_type' => 'sales_return',
                'reference_id' => 601,
                'movement_type' => 'in',
                'quantity_in' => '2.500',
                'quantity_out' => '0.000',
                'unit_cost' => '60.000000',
                'organization_id' => self::TENANT['organization_id'],
                'organization_unit_id' => self::TENANT['organization_unit_id'],
            ],
        ]);

        $summary = $service->backfillSalesCycle(1, self::TENANT);
        self::assertSame(1, $summary['customer_payments_posted']);
        self::assertSame(0, $summary['skipped']);
        self::assertSame(1, $summary['distribution_deliveries_posted']);
        self::assertSame(1, $summary['sales_returns_posted']);
        self::assertSame([], $summary['errors']);

        $deliveryJournal = self::$db->table('journal_entries')
            ->where('source_type', 'delivery')
            ->where('source_id', 501)
            ->where('journal_code', 'distribution_delivery_post')
            ->get()->getRowArray();
        $returnJournal = self::$db->table('journal_entries')
            ->where('source_type', 'sales_return')
            ->where('source_id', 601)
            ->where('journal_code', 'sales_return_post')
            ->get()->getRowArray();

        self::assertSame('posted', $deliveryJournal['status']);
        self::assertSame('posted', $returnJournal['status']);
        self::assertSame((int) $deliveryJournal['id'], (int) $returnJournal['reversed_from_id']);

        $deliveryRevenue = self::$db->query(
            'SELECT SUM(credit - debit) AS total FROM journal_lines
              WHERE journal_entry_id = ? AND account_id = ?',
            [$deliveryJournal['id'], self::$db->table('chart_of_accounts')->select('id')->where('organization_id', self::TENANT['organization_id'])->where('code', '4000')->get()->getRowArray()['id']]
        )->getRowArray();
        $returnRevenue = self::$db->query(
            'SELECT SUM(debit - credit) AS total FROM journal_lines
              WHERE journal_entry_id = ? AND account_id = ?',
            [$returnJournal['id'], self::$db->table('chart_of_accounts')->select('id')->where('organization_id', self::TENANT['organization_id'])->where('code', '4000')->get()->getRowArray()['id']]
        )->getRowArray();
        self::assertEqualsWithDelta(425.00, (float) $deliveryRevenue['total'], 0.01);
        self::assertEqualsWithDelta(212.50, (float) $returnRevenue['total'], 0.01);

        $retry = $service->backfillSalesCycle(1, self::TENANT);
        self::assertSame([], $retry['errors']);
        self::assertSame(0, $retry['distribution_deliveries_posted']);
        self::assertSame(0, $retry['sales_returns_posted']);
        self::assertSame(3, $retry['skipped']);
        self::assertSame(1, self::$db->table('journal_entries')
            ->where('source_type', 'delivery')
            ->where('source_id', 501)
            ->where('journal_code', 'distribution_delivery_post')
            ->countAllResults());
        self::assertSame(1, self::$db->table('journal_entries')
            ->where('source_type', 'sales_return')
            ->where('source_id', 601)
            ->where('journal_code', 'sales_return_post')
            ->countAllResults());
    }

    public function testPurchaseReturnInvoiceCreditAllocationMigrationCreatesTenantScopedRows(): void
    {
        self::runMigration(
            '2026-12-22-000004_CreatePurchaseReturnInvoiceCredits.php',
            'Modules\\Core\\Database\\Migrations\\CreatePurchaseReturnInvoiceCredits'
        );

        self::$db->table('purchase_return_invoice_allocations')->insert([
            'purchase_return_item_id' => 901,
            'goods_receipt_item_id' => 902,
            'purchase_invoice_id' => 903,
            'quantity_base_allocated' => '2.000',
            'credit_amount' => '125.50',
            'organization_id' => self::TENANT['organization_id'],
            'organization_unit_id' => self::TENANT['organization_unit_id'],
            'created_at' => '2026-12-22 12:00:00',
        ]);

        $row = self::$db->table('purchase_return_invoice_allocations')
            ->where('purchase_invoice_id', 903)
            ->where('organization_id', self::TENANT['organization_id'])
            ->where('organization_unit_id', self::TENANT['organization_unit_id'])
            ->get()->getRowArray();

        self::assertNotEmpty($row);
        self::assertSame('2.000', $row['quantity_base_allocated']);
        self::assertSame('125.50', $row['credit_amount']);
    }

}
