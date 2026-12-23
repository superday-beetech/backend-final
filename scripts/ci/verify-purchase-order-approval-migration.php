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

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-23-000001_CreatePurchaseOrderApprovalEvents.php';

$migration = new Modules\Core\Database\Migrations\CreatePurchaseOrderApprovalEvents();
$migration->up();
$migration->up();

$apps = Config\Database::connect('apps');
if (!$apps->tableExists('purchase_order_approval_events')) {
    throw new RuntimeException('Purchase order approval event ledger was not created.');
}

$requiredFields = [
    'purchase_order_id', 'organization_id', 'organization_unit_id',
    'event_type', 'from_status', 'to_status', 'actor_id', 'reason', 'created_at',
];
foreach ($requiredFields as $field) {
    if (!$apps->fieldExists($field, 'purchase_order_approval_events')) {
        throw new RuntimeException("Missing purchase_order_approval_events.{$field}.");
    }
}

$order = $apps->table('purchase_orders')->select('id, organization_id, organization_unit_id')->orderBy('id', 'ASC')->get(1)->getRowArray();
if (!$order) {
    throw new RuntimeException('Purchase order fixture is required for approval migration verification.');
}

$inserted = $apps->table('purchase_order_approval_events')->insert([
    'purchase_order_id' => (int) $order['id'],
    'organization_id' => (int) $order['organization_id'],
    'organization_unit_id' => (int) $order['organization_unit_id'],
    'event_type' => 'submitted',
    'from_status' => 'draft',
    'to_status' => 'pending',
    'actor_id' => null,
    'reason' => null,
    'created_at' => date('Y-m-d H:i:s'),
]);
if (!$inserted) {
    throw new RuntimeException('Approval event ledger rejected a valid event.');
}
$eventId = (int) $apps->insertID();
$event = $apps->table('purchase_order_approval_events')->where('id', $eventId)->get()->getRowArray();
if (!$event || $event['from_status'] !== 'draft' || $event['to_status'] !== 'pending') {
    throw new RuntimeException('Approval event ledger did not persist the status transition.');
}
$apps->table('purchase_order_approval_events')->where('id', $eventId)->delete();

echo "Purchase order approval migration, idempotency, and audit ledger verified on MySQL.\n";
