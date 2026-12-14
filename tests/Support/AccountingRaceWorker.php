<?php

declare(strict_types=1);

use Config\Database;
use Modules\Accounting\Services\AccountingService;

require_once __DIR__ . '/../bootstrap.php';

$testDatabase = trim((string) getenv('ACN_ACCOUNTING_TEST_DB'));
if (
    $testDatabase === ''
    || preg_match('/^[a-zA-Z0-9_]+$/', $testDatabase) !== 1
    || !preg_match('/_test$/i', $testDatabase)
) {
    fwrite(STDERR, "ACN_ACCOUNTING_TEST_DB must name a dedicated database ending in _test.\\n");
    exit(2);
}

$databaseConfig = config('Database');
$databaseConfig->apps['hostname'] = '127.0.0.1';
$databaseConfig->apps['port'] = 3306;
$databaseConfig->apps['database'] = $testDatabase;
$db = Database::connect('apps', false);
$tenant = ['organization_id' => 2, 'organization_unit_id' => 3];

$db->transBegin();

$existing = $db->table('journal_entries')
    ->where('organization_id', 2)
    ->where('organization_unit_id', 3)
    ->where('source_type', 'expense')
    ->where('source_id', 106)
    ->where('journal_code', 'expense_post')
    ->get()
    ->getRowArray();

if ($existing) {
    fwrite(STDOUT, "EXISTS\n");
    $db->transRollback();
    exit(2);
}

// Signal after the transaction snapshot confirms that the competing journal
// is not yet visible. The parent holds the accounting-period row lock.
fwrite(STDOUT, "READY\n");
fflush(STDOUT);

try {
    $journalId = (new AccountingService($db))->postExpense(
        106,
        'EXP-106',
        '2026-12-14',
        '500.00',
        'cash',
        'Concurrent idempotency test',
        1,
        $tenant
    );

    if ($db->transStatus() === false || !$db->transCommit()) {
        throw new RuntimeException('Worker transaction did not commit.');
    }

    fwrite(STDOUT, 'ID=' . $journalId . "\n");
    fflush(STDOUT);
    exit(0);
} catch (\Throwable $e) {
    $db->transRollback();
    fwrite(STDOUT, 'ERROR=' . $e->getMessage() . "\n");
    fflush(STDOUT);
    exit(1);
}
