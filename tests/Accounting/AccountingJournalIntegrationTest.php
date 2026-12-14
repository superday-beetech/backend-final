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

        self::$db = Database::connect('apps');
        self::dropAccountingSchema();

        self::runMigration('2026-12-13-000002_CreateAccountingCore.php', 'Modules\Core\Database\Migrations\CreateAccountingCore');
        self::runMigration('2026-12-14-000001_CreateAccountTypes.php', 'Modules\Core\Database\Migrations\CreateAccountTypes');
        self::runMigration('2026-12-14-000002_AddAccountTypeIdToChartOfAccounts.php', 'Modules\Core\Database\Migrations\AddAccountTypeIdToChartOfAccounts');
        self::runMigration('2026-12-14-000003_BackfillAccountTypeIdOnChartOfAccounts.php', 'Modules\Core\Database\Migrations\BackfillAccountTypeIdOnChartOfAccounts');
        self::runMigration('2026-12-14-000004_AddForeignKeyAccountTypeIdOnChartOfAccounts.php', 'Modules\Core\Database\Migrations\AddForeignKeyAccountTypeIdOnChartOfAccounts');
        self::runMigration('2026-12-14-000005_AddContraRevenueAccountType.php', 'Modules\Core\Database\Migrations\AddContraRevenueAccountType');
        self::runMigration('2026-12-14-000006_AddAccountingJournalImmutabilityGuards.php', 'Modules\Core\Database\Migrations\AddAccountingJournalImmutabilityGuards');
        self::runMigration('2026-12-14-000007_EnforceChartOfAccountsTypeConsistency.php', 'Modules\Core\Database\Migrations\EnforceChartOfAccountsTypeConsistency');
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::$db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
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

        $lineId = (int) self::$db->table('journal_lines')
            ->select('id')
            ->where('journal_entry_id', $journalId)
            ->get()->getRowArray()['id'];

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

        foreach ([$purchaseReturnId, $stockAdjustmentId] as $journalId) {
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
}
