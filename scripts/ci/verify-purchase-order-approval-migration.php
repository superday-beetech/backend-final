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
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-23-000002_AddPurchaseOrderApprovalOrderForeignKey.php';

$migration = new Modules\Core\Database\Migrations\CreatePurchaseOrderApprovalEvents();
$migration->up();
$migration->up();

$foreignKeyMigration = new Modules\Core\Database\Migrations\AddPurchaseOrderApprovalOrderForeignKey();
$foreignKeyMigration->up();
$foreignKeyMigration->up();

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

$foreignKey = $apps->query(
    "SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_approval_events'
       AND CONSTRAINT_NAME = 'fk_po_approval_order'"
)->getRowArray();
if (!$foreignKey) {
    throw new RuntimeException('Purchase order audit foreign key is missing.');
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

$cancelled = $apps->table('purchase_order_approval_events')->insert([
    'purchase_order_id' => (int) $order['id'],
    'organization_id' => (int) $order['organization_id'],
    'organization_unit_id' => (int) $order['organization_unit_id'],
    'event_type' => 'cancelled',
    'from_status' => 'pending',
    'to_status' => 'cancelled',
    'actor_id' => null,
    'reason' => 'CI cancellation audit verification',
    'created_at' => date('Y-m-d H:i:s'),
]);
if (!$cancelled) {
    throw new RuntimeException('Cancellation event could not be persisted.');
}
$cancelEventId = (int) $apps->insertID();
$cancelEvent = $apps->table('purchase_order_approval_events')->where('id', $cancelEventId)->get()->getRowArray();
if (!$cancelEvent || $cancelEvent['event_type'] !== 'cancelled' || $cancelEvent['from_status'] !== 'pending' || $cancelEvent['to_status'] !== 'cancelled' || $cancelEvent['reason'] !== 'CI cancellation audit verification') {
    throw new RuntimeException('Cancellation event data was not persisted correctly.');
}
$apps->table('purchase_order_approval_events')->where('id', $cancelEventId)->delete();

echo "Purchase order approval migrations, idempotency, foreign key, and cancellation audit ledger verified on MySQL.\n";
