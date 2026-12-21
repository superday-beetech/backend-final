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

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-21-000001_CreatePrinterDeviceConfigurations.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-21-000002_AddPrinterConfigurationVersion.php';

(new Modules\Core\Database\Migrations\CreatePrinterDeviceConfigurations())->up();
(new Modules\Core\Database\Migrations\CreatePrinterDeviceConfigurations())->up();
(new Modules\Core\Database\Migrations\AddPrinterConfigurationVersion())->up();
(new Modules\Core\Database\Migrations\AddPrinterConfigurationVersion())->up();

$apps = Config\Database::connect('apps');
$table = 'printer_device_configurations';
foreach (['organization_id', 'unit_id', 'device_key', 'configuration', 'config_version', 'created_by', 'updated_by'] as $field) {
    if (!$apps->fieldExists($field, $table)) {
        throw new RuntimeException($table . '.' . $field . ' was not created.');
    }
}

$unique = $apps->query('SHOW INDEX FROM ' . $table . ' WHERE Key_name = ?', ['uq_printer_device_scope'])->getResultArray();
if (count($unique) !== 3) {
    throw new RuntimeException('Printer device scope must have a three-column unique key.');
}

$organizationId = 987654320;
$unitId = 987654320;
$deviceKey = '98765432-9876-4876-9876-987654321000';
$now = date('Y-m-d H:i:s');
$configuration = json_encode(['profiles' => [], 'routes' => [
    'receipt' => '', 'label' => '', 'invoice' => '', 'report' => '', 'document' => '',
]], JSON_THROW_ON_ERROR);

$apps->table($table)->insert([
    'organization_id' => $organizationId,
    'unit_id' => $unitId,
    'device_key' => $deviceKey,
    'device_name' => 'CI Printer Terminal',
    'device_type' => 'cashier',
    'configuration' => $configuration,
    'config_version' => 0,
    'created_at' => $now,
    'updated_at' => $now,
]);
$id = (int) $apps->insertID();

$apps->transBegin();
$locked = $apps->query('SELECT config_version FROM ' . $table . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
if ((int) ($locked['config_version'] ?? -1) !== 0) {
    $apps->transRollback();
    throw new RuntimeException('Initial printer configuration version must be zero.');
}
$apps->query('UPDATE ' . $table . ' SET config_version = 1 WHERE id = ? AND config_version = 0', [$id]);
if ($apps->affectedRows() !== 1 || $apps->transStatus() === false) {
    $apps->transRollback();
    throw new RuntimeException('First printer configuration version update failed.');
}
$apps->transCommit();

$apps->query('UPDATE ' . $table . ' SET config_version = 2 WHERE id = ? AND config_version = 0', [$id]);
if ($apps->affectedRows() !== 0) {
    throw new RuntimeException('A stale configuration version was allowed to overwrite a newer version.');
}

$versionRow = $apps->table($table)->select('config_version')->where('id', $id)->get()->getRowArray();
$version = (int) ($versionRow['config_version'] ?? -1);
if ($version !== 1) {
    throw new RuntimeException('Printer configuration version changed after a stale update attempt.');
}

$apps->table($table)->where('id', $id)->delete();

echo "Printer device migration, scoped unique key, idempotent upgrades, and stale-write rejection verified on MySQL.\n";
