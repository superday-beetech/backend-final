<?php

declare(strict_types=1);

define('FCPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
chdir(FCPATH);

defined('SUPPORTPATH') || define('SUPPORTPATH', FCPATH . 'tests' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR);

require FCPATH . 'app/Config/Paths.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

CodeIgniter\Boot::bootConsole($pathsConfig);

$apps = Config\Database::connect('apps');
if ($apps->getDatabase() !== 'cakra_apps') {
    throw new RuntimeException('Cashier shift migration must target cakra_apps.');
}

foreach (['sales', 'cash_transactions', 'expenses', 'customer_payments'] as $table) {
    if (!$apps->tableExists($table)) {
        throw new RuntimeException('Required business table missing: ' . $table);
    }
}

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-18-000003_CreateCashierShiftManagement.php';

(new Modules\Core\Database\Migrations\CreateCashierShiftManagement())->up();

if (!$apps->tableExists('cashier_shifts')) {
    throw new RuntimeException('cashier_shifts table was not created.');
}

foreach (['sales', 'cash_transactions', 'expenses'] as $table) {
    if (!$apps->fieldExists('cashier_shift_id', $table)) {
        throw new RuntimeException($table . '.cashier_shift_id was not created.');
    }
}

if (!$apps->fieldExists('active_cashier_user_id', 'cashier_shifts')) {
    throw new RuntimeException('Generated active cashier identity column was not created.');
}

foreach (['uq_cashier_active_shift', 'uq_cashier_shift_number'] as $index) {
    $exists = $apps->query('SHOW INDEX FROM cashier_shifts WHERE Key_name = ?', [$index])->getRowArray();
    if (!$exists) {
        throw new RuntimeException('Required cashier shift index missing: ' . $index);
    }
}

echo "Cashier shift schema migration completed successfully on cakra_apps.\n";
