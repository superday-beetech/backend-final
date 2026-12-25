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
$db->query(
    "CREATE TABLE IF NOT EXISTS auth_permissions (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        description TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS route_registry (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        module VARCHAR(100) NOT NULL,
        controller VARCHAR(190) NOT NULL,
        method VARCHAR(100) NOT NULL,
        endpoint VARCHAR(300) NOT NULL,
        url_route VARCHAR(255) NULL,
        namespace VARCHAR(255) NULL,
        is_discovered TINYINT(1) NOT NULL DEFAULT 1,
        is_routable TINYINT(1) NOT NULL DEFAULT 0,
        is_allowed TINYINT(1) NOT NULL DEFAULT 0,
        scan_status VARCHAR(30) NOT NULL DEFAULT 'new',
        last_scanned_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_route_registry_module_endpoint (module, endpoint)
    ) ENGINE=InnoDB"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS route_registry_verbs (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        route_id BIGINT UNSIGNED NOT NULL,
        http_verb VARCHAR(10) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_route_registry_route_verb (route_id, http_verb)
    ) ENGINE=InnoDB"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS route_registry_permissions (
        id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        route_id BIGINT UNSIGNED NOT NULL,
        permission VARCHAR(100) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_route_registry_permission (route_id, permission)
    ) ENGINE=InnoDB"
);

require_once FCPATH . 'app/Database/Migrations/2026-12-24-000001_AddPurchaseOrderWorkflowPermissions.php';

$migration = new App\Database\Migrations\AddPurchaseOrderWorkflowPermissions();
$migration->up();
$migration->up();

$expectedPermissions = [
    'procurement.purchase-api.submit',
    'procurement.purchase-api.approve',
    'procurement.purchase-api.reject',
    'procurement.purchase-api.cancel',
    'procurement.purchase-api.review',
    'procurement.purchase-api.final-approve',
    'procurement.workflow.manage',
];
$permissions = $db->table('auth_permissions')->whereIn('name', $expectedPermissions)->countAllResults();
if ($permissions !== count($expectedPermissions)) {
    throw new RuntimeException('PO workflow RBAC permissions were not registered idempotently.');
}

$expectedRoutes = [
    'workflowConfigView' => 'GET',
    'workflowConfigAction' => 'POST',
    'approve' => 'POST',
    'submit' => 'POST',
    'reject' => 'POST',
    'cancel' => 'POST',
];
foreach ($expectedRoutes as $method => $verb) {
    $endpoint = 'PurchaseApiController::' . $method;
    $route = $db->table('route_registry')
        ->where('module', 'Procurement')
        ->where('endpoint', $endpoint)
        ->where('is_discovered', 1)
        ->where('is_routable', 1)
        ->where('is_allowed', 1)
        ->get()->getRowArray();
    if (!$route) {
        throw new RuntimeException('PO workflow endpoint is not enabled in Route Registry: ' . $endpoint);
    }
    $registeredVerb = $db->table('route_registry_verbs')
        ->where('route_id', (int) $route['id'])
        ->where('http_verb', $verb)
        ->countAllResults();
    if ($registeredVerb !== 1) {
        throw new RuntimeException('PO workflow HTTP verb is missing: ' . $endpoint . ' ' . $verb);
    }
}

// Verify the dedicated Route Registry API CRUD policy and its migration.
$registryApi = [
    ['registered', 'GET', 'routeregistry.registered'],
    ['scan', 'GET', 'routeregistry.scan'],
    ['apply', 'POST', 'routeregistry.apply'],
    ['getVerbs', 'GET', 'routeregistry.getverbs'],
    ['saveVerbs', 'POST', 'routeregistry.update'],
    ['updateStatus', 'PATCH', 'routeregistry.update'],
];

$now = date('Y-m-d H:i:s');
$nextRouteId = 117;
$nextVerbId = (int) ($db->table('route_registry_verbs')->selectMax('id', 'max_id')->get()->getRowArray()['max_id'] ?? 0) + 1;
$nextPermissionId = (int) ($db->table('auth_permissions')->selectMax('id', 'max_id')->get()->getRowArray()['max_id'] ?? 0) + 1;

foreach ($registryApi as [$method, $verb, $permission]) {
    $endpoint = 'RouteRegistryApiController::' . $method;
    $db->table('route_registry')->insert([
        'id' => $nextRouteId,
        'module' => 'RouteRegistry',
        'controller' => 'RouteRegistryApiController',
        'method' => $method,
        'endpoint' => $endpoint,
        'url_route' => null,
        'namespace' => 'Modules\\RouteRegistry\\Controllers\\API\\V1\\RouteRegistryApiController',
        'is_discovered' => 1,
        'is_routable' => 1,
        'is_allowed' => 1,
        'scan_status' => 'scanned',
        'last_scanned_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $db->table('route_registry_verbs')->insert([
        'id' => $nextVerbId++,
        'route_id' => $nextRouteId,
        'http_verb' => $method === 'apply' ? 'GET' : $verb,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    if ($db->table('auth_permissions')->where('name', $permission)->countAllResults() === 0) {
        $db->table('auth_permissions')->insert([
            'id' => $nextPermissionId++,
            'name' => $permission,
            'description' => 'Route Registry API permission test.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
    $nextRouteId++;
}

require_once FCPATH . 'app/Database/Migrations/2026-12-25-000001_AddRouteRegistryApplyPostVerb.php';
$routeRegistryMigration = new App\\Database\\Migrations\\AddRouteRegistryApplyPostVerb();
$routeRegistryMigration->up();
$routeRegistryMigration->up();

$applyRoute = $db->table('route_registry')
    ->where('module', 'RouteRegistry')
    ->where('endpoint', 'RouteRegistryApiController::apply')
    ->get()->getRowArray();
if (!$applyRoute) {
    throw new RuntimeException('Route Registry apply endpoint was not seeded for migration verification.');
}
$applyPost = $db->table('route_registry_verbs')
    ->where('route_id', (int) $applyRoute['id'])
    ->where('http_verb', 'POST')
    ->countAllResults();
$applyGet = $db->table('route_registry_verbs')
    ->where('route_id', (int) $applyRoute['id'])
    ->where('http_verb', 'GET')
    ->countAllResults();
if ($applyPost !== 1 || $applyGet !== 0) {
    throw new RuntimeException('Route Registry apply must accept POST only after migration.');
}

foreach ($registryApi as [$method, $verb, $permission]) {
    $route = $db->table('route_registry')
        ->where('module', 'RouteRegistry')
        ->where('endpoint', 'RouteRegistryApiController::' . $method)
        ->get()->getRowArray();
    $mapping = $db->table('route_registry_permissions')
        ->where('route_id', (int) $route['id'])
        ->where('permission', $permission)
        ->countAllResults();
    if ($mapping !== 1) {
        throw new RuntimeException('Route Registry API permission mapping is missing: ' . $method);
    }
}

echo "PO workflow RBAC permissions, enabled Route Registry endpoints, HTTP verbs, and migration idempotency verified on MySQL.\n";
