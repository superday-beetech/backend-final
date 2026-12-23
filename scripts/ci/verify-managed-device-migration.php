<?php

declare(strict_types=1);

define('FCPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
chdir(FCPATH);
defined('SUPPORTPATH') || define('SUPPORTPATH', FCPATH . 'tests' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR);
require FCPATH . 'app/Config/Paths.php';
$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';
if (!defined('ENVIRONMENT')) define('ENVIRONMENT', 'testing');
CodeIgniter\Boot::bootConsole($pathsConfig);

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-23-000003_CreateManagedDevices.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-23-000004_AddManagedDeviceToken.php';
$migration = new Modules\Core\Database\Migrations\CreateManagedDevices();
$migration->up();
$migration->up();
$tokenMigration = new Modules\\Core\\Database\\Migrations\\AddManagedDeviceToken();
$tokenMigration->up();
$tokenMigration->up();

$apps = Config\Database::connect('apps');
foreach (['organization_id', 'unit_id', 'device_key_hash', 'device_token_hash', 'status', 'capabilities', 'network', 'last_seen_at'] as $field) {
    if (!$apps->fieldExists($field, 'managed_devices')) throw new RuntimeException('managed_devices.' . $field . ' missing.');
}
foreach (['device_id', 'event_type', 'from_status', 'to_status', 'actor_id'] as $field) {
    if (!$apps->fieldExists($field, 'managed_device_events')) throw new RuntimeException('managed_device_events.' . $field . ' missing.');
}
$unique = $apps->query('SHOW INDEX FROM managed_devices WHERE Key_name = ?', ['uq_managed_device_key'])->getResultArray();
if (count($unique) !== 3) throw new RuntimeException('Managed device identity must be unique per organization and unit.');

$organizationId = 987654321;
$unitId = 987654321;
$keyHash = hash('sha256', '98765432-9876-4876-9876-987654321001');
$now = date('Y-m-d H:i:s');
$apps->table('managed_devices')->insert([
    'organization_id' => $organizationId, 'unit_id' => $unitId, 'device_key_hash' => $keyHash,
    'device_token_hash' => hash('sha256', 'ci-managed-device-token'), 'device_name' => 'CI Managed Terminal', 'device_type' => 'cashier', 'status' => 'pending',
    'capabilities' => json_encode(['camera' => true]), 'network' => json_encode(['online' => true]),
    'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
]);
$id = (int) $apps->insertID();
$apps->table('managed_device_events')->insert([
    'device_id' => $id, 'organization_id' => $organizationId, 'unit_id' => $unitId,
    'event_type' => 'status_changed', 'from_status' => 'pending', 'to_status' => 'active',
]);
$event = $apps->table('managed_device_events')->where('device_id', $id)->get()->getRowArray();
if (!$event || $event['to_status'] !== 'active') throw new RuntimeException('Managed device audit event could not be persisted.');
$apps->table('managed_device_events')->where('device_id', $id)->delete();
$apps->table('managed_devices')->where('id', $id)->delete();

echo "Managed device migration, scoped identity, idempotence, and audit event verified on MySQL.\n";
