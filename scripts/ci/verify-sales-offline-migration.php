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

$core = Config\Database::connect('default');
$apps = Config\Database::connect('apps');

if ($core->getDatabase() !== 'cakra' || $apps->getDatabase() !== 'cakra_apps') {
    throw new RuntimeException('POS offline migration must keep core= cakra and business= cakra_apps.');
}

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-18-000006_CreateSalesOfflineSyncSupport.php';

(new Modules\Core\Database\Migrations\CreateSalesOfflineSyncSupport())->up();

foreach ([
    'id',
    'user_id',
    'idempotency_key',
    'payload_hash',
    'organization_id',
    'organization_unit_id',
    'sale_id',
    'created_at',
    'updated_at',
] as $column) {
    if (!$apps->fieldExists($column, 'sale_sync_requests')) {
        throw new RuntimeException('sale_sync_requests.' . $column . ' is missing after migration.');
    }
}

foreach ([
    'location_code',
    'organization_id',
    'organization_unit_id',
    'sale_number',
] as $column) {
    if (!$apps->fieldExists($column, 'sales_number_reservations')) {
        throw new RuntimeException('sales_number_reservations.' . $column . ' is missing after migration.');
    }
}

foreach ([
    'uq_sale_sync_user_key',
    'idx_ssr_sale_created',
    'idx_sale_sync_requests_tenant_unit',
] as $index) {
    $exists = $apps->query(
        'SHOW INDEX FROM sale_sync_requests WHERE Key_name = ?',
        [$index]
    )->getRowArray();

    if (!$exists) {
        throw new RuntimeException('Required idempotency index missing: ' . $index);
    }
}

foreach ([
    'uq_snr_tenant_number',
    'idx_snr_org_unit_status',
] as $index) {
    $exists = $apps->query(
        'SHOW INDEX FROM sales_number_reservations WHERE Key_name = ?',
        [$index]
    )->getRowArray();

    if (!$exists) {
        throw new RuntimeException('Required reservation index missing: ' . $index);
    }
}

$numberLength = (int) ($apps->query(
    'SELECT CHARACTER_MAXIMUM_LENGTH
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?',
    ['sales_number_reservations', 'sale_number']
)->getRowArray()['CHARACTER_MAXIMUM_LENGTH'] ?? 0);

if ($numberLength !== 50) {
    throw new RuntimeException('Reservation sale_number must support 50 characters.');
}

require_once FCPATH . 'modules/Sales/Config/SalesPolicy.php';
$policy = new Modules\Sales\Config\SalesPolicy();
if ($policy->saleDateMaxAgeHours !== 24) {
    throw new RuntimeException('Offline POS sale date tolerance must be 24 hours.');
}

echo "POS offline/idempotency migration verified on cakra_apps.\n";
