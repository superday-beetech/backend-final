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
$beforePayments = (int) $apps->table('customer_payments')->countAllResults();
$beforeAllocations = (int) $apps->table('customer_payment_allocations')->countAllResults();

require_once FCPATH . 'app/Database/Migrations/2026-12-27-000001_CreateSalesOrderWorkflow.php';
require_once FCPATH . 'app/Database/Migrations/2026-12-27-000002_AddSalesInvoiceCustomerPaymentAllocation.php';
require_once FCPATH . 'app/Database/Migrations/2026-12-27-000003_AddSalesFulfillmentDistributionBridge.php';
require_once FCPATH . 'app/Database/Migrations/2026-12-27-000004_CreateDeliveryEvents.php';
require_once FCPATH . 'app/Database/Migrations/2026-12-27-000005_AddSalesFulfillmentLineDiscounts.php';
require_once FCPATH . 'app/Database/Migrations/2027-01-02-000002_AllowMultipleSalesFulfillmentDeliveries.php';
require_once FCPATH . 'app/Database/Migrations/2027-01-02-000004_SeedSalesDeliveryRouteAccess.php';
require_once FCPATH . 'app/Database/Migrations/2027-01-02-000005_AddSalesDeliveryIdempotency.php';

(new App\Database\Migrations\CreateSalesOrderWorkflow())->up();
(new App\Database\Migrations\AddSalesInvoiceCustomerPaymentAllocation())->up();
(new App\Database\Migrations\AddSalesFulfillmentDistributionBridge())->up();
(new App\Database\Migrations\CreateDeliveryEvents())->up();
(new App\Database\Migrations\AddSalesFulfillmentLineDiscounts())->up();
(new App\Database\Migrations\AllowMultipleSalesFulfillmentDeliveries())->up();
(new App\Database\Migrations\SeedSalesDeliveryRouteAccess())->up();
(new App\Database\Migrations\AddSalesDeliveryIdempotency())->up();

$apps = Config\Database::connect('apps');
$core = Config\Database::connect('default');

$requiredTables = [
    'sales_orders',
    'sales_order_items',
    'sales_order_approvals',
    'sales_order_reservations',
    'sales_fulfillments',
    'sales_fulfillment_items',
    'sales_invoices',
    'sales_invoice_items',
    'delivery_events',
];
foreach ($requiredTables as $table) {
    if (!$apps->tableExists($table)) {
        throw new RuntimeException('Sales workflow table missing from cakra_apps: ' . $table);
    }
}
if ($core->tableExists('sales_orders')) {
    throw new RuntimeException('Sales workflow tables must not be created in the core database.');
}

foreach ([
    ['sales_fulfillment_items', 'discount_amount'],
    ['sales_invoice_items', 'discount_amount'],
    ['customer_payments', 'sales_invoice_id'],
    ['customer_payments', 'idempotency_key'],
    ['customer_payment_allocations', 'sales_invoice_id'],
    ['deliveries', 'sales_fulfillment_id'],
    ['deliveries', 'carrier_name'],
    ['deliveries', 'tracking_number'],
    ['deliveries', 'shipped_at'],
    ['deliveries', 'delivered_at'],
    ['deliveries', 'received_by'],
    ['deliveries', 'proof_of_delivery'],
    ['delivery_items', 'sales_fulfillment_item_id'],
] as [$table, $column]) {
    if (!$apps->fieldExists($column, $table)) {
        throw new RuntimeException('Sales workflow migration column missing: ' . $table . '.' . $column);
    }
}

$nullableColumns = [
    ['deliveries', 'distribution_order_id'],
    ['delivery_items', 'distribution_item_id'],
];
foreach ($nullableColumns as [$table, $column]) {
    $row = $apps->query(
        'SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    )->getRowArray();
    if (($row['IS_NULLABLE'] ?? 'NO') !== 'YES') {
        throw new RuntimeException($table . '.' . $column . ' must remain nullable for Sales Order delivery documents.');
    }
}

$deliveryRoutes = $core->table('route_registry')
    ->where('module', 'Logistic')
    ->like('endpoint', 'SalesFulfillmentDeliveryApiController::', 'after')
    ->where('is_discovered', 1)->where('is_routable', 1)->where('is_allowed', 1)
    ->countAllResults();
if ($deliveryRoutes !== 6) {
    throw new RuntimeException('Sales Delivery API endpoints are not fully registered and allowed.');
}
$fulfillmentListRoute = $core->table('route_registry')
    ->where('module', 'Sales')
    ->where('endpoint', 'SalesFulfillmentApiController::index')
    ->where('is_discovered', 1)->where('is_routable', 1)->where('is_allowed', 1)
    ->get()->getRowArray();
if (!$fulfillmentListRoute) {
    throw new RuntimeException('Sales Fulfillment list endpoint used by Sales Deliveries is not registered.');
}
if ($core->table('route_registry_verbs')->where('route_id', (int) $fulfillmentListRoute['id'])->where('http_verb', 'GET')->countAllResults() !== 1) {
    throw new RuntimeException('Sales Fulfillment list endpoint GET verb is not registered.');
}

foreach (['sales.delivery.view', 'sales.delivery.create', 'sales.delivery.dispatch', 'sales.delivery.receive', 'sales.delivery.cancel'] as $permission) {
    if ($core->table('auth_permissions')->where('name', $permission)->countAllResults() !== 1) {
        throw new RuntimeException('Sales Delivery permission missing: ' . $permission);
    }
}

foreach (['idempotency_key', 'request_hash'] as $column) {
    if (!$apps->fieldExists($column, 'deliveries')) {
        throw new RuntimeException('Sales Delivery idempotency column missing: ' . $column);
    }
}
$idempotencyIndex = $apps->query(
    "SELECT COUNT(*) AS total FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'deliveries'
        AND INDEX_NAME = 'uq_delivery_tenant_idempotency' AND NON_UNIQUE = 0"
)->getRowArray();
if ((int) ($idempotencyIndex['total'] ?? 0) < 1) {
    throw new RuntimeException('Tenant-scoped Sales Delivery idempotency index is missing.');
}

$deliveryUniqueIndex = $apps->query(
    "SELECT COUNT(*) AS total FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'deliveries'
        AND INDEX_NAME = 'uq_delivery_sales_fulfillment' AND NON_UNIQUE = 0"
)->getRowArray();
if ((int) ($deliveryUniqueIndex['total'] ?? 0) !== 0) {
    throw new RuntimeException('Sales Fulfillment must support multiple delivery documents.');
}
$deliveryLookupIndex = $apps->query(
    "SELECT COUNT(*) AS total FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'deliveries'
        AND INDEX_NAME = 'idx_delivery_sales_fulfillment_tenant' AND NON_UNIQUE = 1"
)->getRowArray();
if ((int) ($deliveryLookupIndex['total'] ?? 0) < 1) {
    throw new RuntimeException('Tenant-scoped Sales Fulfillment delivery lookup index is missing.');
}

$allocationTargetType = $apps->query(
    'SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?',
    ['customer_payment_allocations', 'target_type']
)->getRowArray();
if (!str_contains((string) ($allocationTargetType['GENERATION_EXPRESSION'] ?? ''), 'sales_invoice')) {
    throw new RuntimeException('Customer payment allocation target_type does not support Sales Invoice.');
}

$triggerCount = (int) $apps->query(
    "SELECT COUNT(*) AS total
       FROM information_schema.TRIGGERS
      WHERE TRIGGER_SCHEMA = DATABASE()
        AND TRIGGER_NAME IN ('trg_cpa_validate_before_insert', 'trg_cpa_validate_before_update')"
)->getRowArray()['total'];
if ($triggerCount !== 2) {
    throw new RuntimeException('Customer payment allocation validation triggers were not recreated.');
}

// Exercise the new Sales Invoice target through the real MySQL allocation trigger.
// All fixture rows are rolled back so the CI database remains unchanged.
$customer = $apps->table('customers')
    ->where('organization_id', 2)
    ->where('is_active', 1)
    ->get()->getRowArray();
if (!$customer) {
    throw new RuntimeException('Sales migration smoke test requires an active organization customer fixture.');
}
$testToken = strtoupper(bin2hex(random_bytes(5)));
$now = date('Y-m-d H:i:s');
$apps->transBegin();
try {
    $apps->table('sales_invoices')->insert([
        'organization_id' => 2,
        'organization_unit_id' => 3,
        'sales_order_id' => 999999,
        'sales_fulfillment_id' => 999999,
        'invoice_number' => 'CI-SI-' . $testToken,
        'customer_id' => (int) $customer['id'],
        'invoice_date' => date('Y-m-d'),
        'status' => 'unpaid',
        'subtotal' => 1,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 1,
        'paid_amount' => 0,
        'created_by' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $testInvoiceId = (int) $apps->insertID();
    $apps->table('customer_payments')->insert([
        'payment_number' => 'CI-CP-' . $testToken,
        'customer_id' => (int) $customer['id'],
        'sales_invoice_id' => $testInvoiceId,
        'payment_date' => date('Y-m-d'),
        'amount' => 1,
        'payment_method' => 'cash',
        'reference_number' => 'CI-SALES-INVOICE-ALLOCATION',
        'created_by' => 1,
        'created_at' => $now,
        'updated_at' => $now,
        'organization_id' => 2,
        'organization_unit_id' => 3,
        'idempotency_key' => 'CI-' . $testToken,
    ]);
    $testPaymentId = (int) $apps->insertID();
    $apps->table('customer_payment_allocations')->insert([
        'customer_payment_id' => $testPaymentId,
        'sale_id' => null,
        'distribution_order_id' => null,
        'sales_invoice_id' => $testInvoiceId,
        'allocated_amount' => 1,
        'allocation_date' => date('Y-m-d'),
        'created_by' => 1,
        'organization_id' => 2,
        'organization_unit_id' => 3,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $target = $apps->table('customer_payment_allocations')
        ->select('target_type, target_id')
        ->where('customer_payment_id', $testPaymentId)
        ->get()->getRowArray();
    if (($target['target_type'] ?? null) !== 'sales_invoice' || (int) ($target['target_id'] ?? 0) !== $testInvoiceId) {
        throw new RuntimeException('Sales Invoice payment allocation generated target is incorrect.');
    }
    $apps->transRollback();
} catch (Throwable $e) {
    $apps->transRollback();
    throw $e;
}

$afterPayments = (int) $apps->table('customer_payments')->countAllResults();
$afterAllocations = (int) $apps->table('customer_payment_allocations')->countAllResults();
if ($afterPayments !== $beforePayments || $afterAllocations !== $beforeAllocations) {
    throw new RuntimeException('Sales workflow migration changed existing customer payment ledger row counts.');
}

echo "Sales Order, fulfillment, invoice, invoice payment, Distribution bridge and audit migrations passed on MySQL 8.4.\n";
