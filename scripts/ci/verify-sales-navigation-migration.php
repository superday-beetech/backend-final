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

$db = Config\Database::connect('default');
$db->query("CREATE TABLE IF NOT EXISTS auth_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS menus (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    url VARCHAR(255) NOT NULL,
    icon VARCHAR(50) NULL,
    description TEXT NULL,
    parent_id BIGINT UNSIGNED NULL,
    position VARCHAR(30) NOT NULL,
    section VARCHAR(30) NOT NULL,
    sequence INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_divider TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_menu_scope_slug (position, section, slug)
) ENGINE=InnoDB");
$db->query("CREATE TABLE IF NOT EXISTS menu_groups (
    menu_id BIGINT UNSIGNED NOT NULL,
    group_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (menu_id, group_name)
) ENGINE=InnoDB");

if ((int) $db->table('auth_groups')->countAllResults() === 0) {
    foreach (['superadmin', 'admin', 'User', 'developer'] as $groupName) {
        $db->table('auth_groups')->insert([
            'name' => $groupName,
            'description' => 'Sales navigation migration test fixture.',
        ]);
    }
}

require_once FCPATH . 'app/Database/Migrations/2026-12-27-000006_SeedSalesNavigationMenus.php';
$migration = new App\Database\Migrations\SeedSalesNavigationMenus();
$migration->up();
$migration->up();

// Fixture tautan Pharmacy lama yang harus dinonaktifkan, bukan dihapus.
$db->table('menus')->insert([
    'title' => 'Distribusi Farmasi (legacy)',
    'slug' => 'pharmacy-distribution-legacy',
    'url' => '/pharmacy/distribution/orders',
    'position' => 'sidebar',
    'section' => 'frontend',
    'is_active' => 1,
]);

require_once FCPATH . 'app/Database/Migrations/2026-12-28-000001_MoveDistributionNavigationToSalesAndLogistics.php';
$ownershipMigration = new App\Database\Migrations\MoveDistributionNavigationToSalesAndLogistics();
$ownershipMigration->up();
$ownershipMigration->up();

require_once FCPATH . 'app/Database/Migrations/2027-01-02-000003_PlaceSalesDeliveriesUnderSales.php';
$deliveryOwnershipMigration = new App\Database\Migrations\PlaceSalesDeliveriesUnderSales();
$deliveryOwnershipMigration->up();
$deliveryOwnershipMigration->up();

if (!$db->fieldExists('component_key', 'menus')) {
    throw new RuntimeException('menus.component_key was not added by the Sales navigation migration.');
}

$expected = [
    'sales' => null,
    'sales-dashboard' => 'sales/SalesDashboardView',
    'sales-orders' => null,
    'sales-orders-list' => 'sales/SalesOrdersView',
    'sales-orders-create' => 'sales/SalesOrderCreateView',
    'sales-orders-approvals' => 'sales/SalesOrdersView',
    'sales-orders-history' => 'sales/SalesOrdersView',
    'sales-fulfillment' => null,
    'sales-fulfillment-list' => 'sales/SalesFulfillmentView',
    'sales-delivery-history' => 'sales/SalesShipmentView',
    'sales-invoices' => 'sales/SalesInvoicesView',
    'sales-customer-payments' => 'finance/CustomerPaymentView',
    'sales-pos' => 'sales/PosView',
];

foreach ($expected as $slug => $componentKey) {
    $menu = $db->table('menus')
        ->where('position', 'sidebar')
        ->where('section', 'frontend')
        ->where('slug', $slug)
        ->get()->getRowArray();

    if (!$menu) {
        throw new RuntimeException('Sales navigation menu is missing: ' . $slug);
    }
    if (($menu['component_key'] ?? null) !== $componentKey) {
        throw new RuntimeException('Sales navigation component_key mismatch: ' . $slug);
    }
    if ((int) $db->table('menu_groups')->where('menu_id', (int) $menu['id'])->countAllResults() < 1) {
        throw new RuntimeException('Sales navigation has no group visibility assignment: ' . $slug);
    }
}

$parent = $db->table('menus')->where('slug', 'sales')->where('section', 'frontend')->get()->getRowArray();
$orders = $db->table('menus')->where('slug', 'sales-orders')->where('section', 'frontend')->get()->getRowArray();
$ordersList = $db->table('menus')->where('slug', 'sales-orders-list')->where('section', 'frontend')->get()->getRowArray();
if ((int) ($orders['parent_id'] ?? 0) !== (int) $parent['id']) {
    throw new RuntimeException('Sales Orders must be nested under Sales.');
}
if ((int) ($ordersList['parent_id'] ?? 0) !== (int) $orders['id']) {
    throw new RuntimeException('Daftar Pesanan must be nested under Sales Orders.');
}

$ownershipExpected = [
    'logistics' => null,
    'logistics-deliveries' => 'logistic/distribution/views/DeliveryView',
    'logistics-sales-deliveries' => 'logistic/views/SalesShipmentView',
    'sales-distribution' => null,
    'sales-distribution-orders' => 'sales/distribution/views/DistributionOrderView',
];

foreach ($ownershipExpected as $slug => $componentKey) {
    $menu = $db->table('menus')
        ->where('position', 'sidebar')
        ->where('section', 'frontend')
        ->where('slug', $slug)
        ->get()->getRowArray();

    if (!$menu || ($menu['component_key'] ?? null) !== $componentKey) {
        throw new RuntimeException('Distribution/Logistics navigation mapping is missing or invalid: ' . $slug);
    }
    if ((int) $db->table('menu_groups')->where('menu_id', (int) $menu['id'])->countAllResults() !== count($db->table('auth_groups')->get()->getResultArray())) {
        throw new RuntimeException('Distribution/Logistics menu visibility assignment is incomplete: ' . $slug);
    }
}

$logistics = $db->table('menus')->where('slug', 'logistics')->where('section', 'frontend')->get()->getRowArray();
$deliveryMenu = $db->table('menus')->where('slug', 'logistics-deliveries')->where('section', 'frontend')->get()->getRowArray();
$salesDeliveryMenu = $db->table('menus')->where('slug', 'sales-deliveries')->where('section', 'frontend')->get()->getRowArray();
$distributionMenu = $db->table('menus')->where('slug', 'sales-distribution')->where('section', 'frontend')->get()->getRowArray();
$distributionOrdersMenu = $db->table('menus')->where('slug', 'sales-distribution-orders')->where('section', 'frontend')->get()->getRowArray();
if ((int) $deliveryMenu['parent_id'] !== (int) $logistics['id'] || (int) $salesDeliveryMenu['parent_id'] !== (int) $parent['id']) {
    throw new RuntimeException('Distribution deliveries must remain under Logistics and Sales Deliveries must be nested under Sales.');
}
if (($salesDeliveryMenu['url'] ?? '') !== '/sales/deliveries' || ($salesDeliveryMenu['component_key'] ?? '') !== 'logistic/views/SalesShipmentView') {
    throw new RuntimeException('Sales Deliveries route/component mapping is incorrect.');
}
if ((int) $distributionMenu['parent_id'] !== (int) $parent['id'] || (int) $distributionOrdersMenu['parent_id'] !== (int) $distributionMenu['id']) {
    throw new RuntimeException('Distribution orders must be nested under Sales.');
}

$legacyPharmacy = $db->table('menus')->where('slug', 'pharmacy-distribution-legacy')->get()->getRowArray();
$legacySalesDelivery = $db->table('menus')->where('slug', 'sales-delivery-history')->get()->getRowArray();
if ((int) ($legacyPharmacy['is_active'] ?? 1) !== 0 || (int) ($legacySalesDelivery['is_active'] ?? 1) !== 0) {
    throw new RuntimeException('Legacy Pharmacy/Sales delivery links were not deactivated.');
}

$count = (int) $db->table('menus')
    ->where('position', 'sidebar')
    ->where('section', 'frontend')
    ->whereIn('slug', array_keys($expected))
    ->countAllResults();
if ($count !== count($expected)) {
    throw new RuntimeException('Sales navigation migration is not idempotent.');
}

echo "Sales navigation menu tree, component mappings, group visibility, and idempotency verified on MySQL.\n";
