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
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-23-000006_CreatePurchaseOrderWorkflowSteps.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-24-000001_AddPurchaseOrderWorkflowStepPermissions.php';

$migration = new Modules\Core\Database\Migrations\CreatePurchaseOrderApprovalEvents();
$migration->up();
$migration->up();

$foreignKeyMigration = new Modules\Core\Database\Migrations\AddPurchaseOrderApprovalOrderForeignKey();
$foreignKeyMigration->up();
$foreignKeyMigration->up();

$workflowMigration = new \Modules\Core\Database\Migrations\CreatePurchaseOrderWorkflowSteps();
$workflowMigration->up();
$workflowMigration->up();

$workflowPermissionMigration = new \\Modules\\Core\\Database\\Migrations\\AddPurchaseOrderWorkflowStepPermissions();
$workflowPermissionMigration->up();
$workflowPermissionMigration->up();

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

if (!$apps->tableExists('purchase_order_workflow_configs') || !$apps->tableExists('purchase_order_workflow_steps')) {
    throw new RuntimeException('Configurable purchase order workflow tables were not created.');
}
foreach (['workflow_round', 'step_order', 'step_key', 'step_label', 'required_permission', 'status', 'actor_id', 'acted_at', 'reason'] as $field) {
    if (!$apps->fieldExists($field, 'purchase_order_workflow_steps')) {
        throw new RuntimeException("Missing purchase_order_workflow_steps.{$field}.");
    }
}
$configJson = json_encode([
    ['key' => 'approve', 'label' => 'Persetujuan Awal', 'permission' => 'procurement.purchase-api.approve'],
    ['key' => 'review', 'label' => 'Review', 'permission' => 'procurement.purchase-api.review'],
    ['key' => 'final_approve', 'label' => 'Persetujuan Akhir', 'permission' => 'procurement.purchase-api.final-approve'],
], JSON_THROW_ON_ERROR);
$apps->table('purchase_order_workflow_configs')->insert([
    'organization_id' => (int) $order['organization_id'],
    'organization_unit_id' => (int) $order['organization_unit_id'],
    'workflow_name' => 'CI sequential workflow',
    'steps_json' => $configJson,
    'is_active' => 1,
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$configId = (int) $apps->insertID();
$config = $apps->table('purchase_order_workflow_configs')->where('id', $configId)->get()->getRowArray();
if (!$config || count(json_decode((string) $config['steps_json'], true, 512, JSON_THROW_ON_ERROR)) !== 3) {
    throw new RuntimeException('Three-stage unit workflow configuration was not persisted.');
}
$workflowIds = [];
foreach ([
    ['approve', 'Persetujuan Awal', 'procurement.purchase-api.approve', 'waiting'],
    ['review', 'Review', 'procurement.purchase-api.review', 'queued'],
    ['final_approve', 'Persetujuan Akhir', 'procurement.purchase-api.final-approve', 'queued'],
] as $index => $step) {
    $apps->table('purchase_order_workflow_steps')->insert([
        'purchase_order_id' => (int) $order['id'],
        'organization_id' => (int) $order['organization_id'],
        'organization_unit_id' => (int) $order['organization_unit_id'],
        'workflow_config_id' => $configId,
        'workflow_round' => 900,
        'step_order' => $index + 1,
        'step_key' => $step[0],
        'step_label' => $step[1],
        'required_permission' => $step[2],
        'status' => $step[3],
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $workflowIds[] = (int) $apps->insertID();
}
$persistedSteps = $apps->table('purchase_order_workflow_steps')
    ->where('purchase_order_id', (int) $order['id'])
    ->where('workflow_round', 900)
    ->orderBy('step_order', 'ASC')->get()->getResultArray();
if (count($persistedSteps) !== 3 || $persistedSteps[0]['status'] !== 'waiting' || $persistedSteps[1]['status'] !== 'queued' || $persistedSteps[2]['step_key'] !== 'final_approve' || $persistedSteps[1]['required_permission'] !== 'procurement.purchase-api.review') {
    throw new RuntimeException('Sequential workflow snapshot was not persisted in the required order.');
}
$apps->table('purchase_order_workflow_steps')->whereIn('id', $workflowIds)->delete();
$apps->table('purchase_order_workflow_configs')->where('id', $configId)->delete();

echo "Purchase order approval audit and configurable sequential workflow migrations, idempotency, foreign key, and three-stage snapshot verified on MySQL.\n";
