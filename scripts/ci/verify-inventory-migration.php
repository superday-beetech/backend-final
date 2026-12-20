<?php

declare(strict_types=1);

define('FCPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
chdir(FCPATH);

defined('SUPPORTPATH') || define('SUPPORTPATH', FCPATH . 'tests' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR);

require FCPATH . 'app/Config/Paths.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development');
}

CodeIgniter\Boot::bootConsole($pathsConfig);

// Composer intentionally excludes migration classes from optimized classmaps.
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000011_AddInventoryTransferDestinationUnit.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000012_GeneralizeInventoryLedger.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000014_EnforceInventoryBalanceInvariants.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-20-000002_CreateInventoryAdjustments.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000002_AddInventoryLocationHierarchy.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000003_ExpandInventoryLocationTypes.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000004_AddStockAdjustmentCancellationAudit.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-20-000001_EnsureInventoryBatchScopeProcedure.php';

(new Modules\Core\Database\Migrations\AddInventoryTransferDestinationUnit())->up();
(new Modules\Core\Database\Migrations\GeneralizeInventoryLedger())->up();
(new Modules\Core\Database\Migrations\EnforceInventoryBalanceInvariants())->up();
(new Modules\Core\Database\Migrations\CreateInventoryAdjustments())->up();
(new Modules\Core\Database\Migrations\AddInventoryLocationHierarchy())->up();
(new Modules\Core\Database\Migrations\ExpandInventoryLocationTypes())->up();
(new Modules\Core\Database\Migrations\AddStockAdjustmentCancellationAudit())->up();

$apps = Config\Database::connect('apps');

// Exercise recovery on an installation whose legacy triggers survived but
// whose referenced routine was omitted from the database export.
$apps->query('DROP PROCEDURE IF EXISTS sp_assert_batch_scope');
(new Modules\Core\Database\Migrations\EnsureInventoryBatchScopeProcedure())->up();

if (!$apps->tableExists('stock_adjustments') || !$apps->tableExists('stock_adjustment_items')) {
    throw new RuntimeException('Stock adjustment migration did not create its document tables.');
}
if (!$apps->fieldExists('parent_location_id', 'inventory_locations')) {
    throw new RuntimeException('Warehouse hierarchy migration did not create inventory_locations.parent_location_id.');
}
if (!$apps->fieldExists('cancelled_by', 'stock_adjustments') || !$apps->fieldExists('cancelled_at', 'stock_adjustments')) {
    throw new RuntimeException('Stock adjustment cancellation audit columns were not created.');
}

$locationType = $apps->query(
    'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?',
    ['inventory_locations', 'location_type']
)->getRowArray();
$locationEnum = (string) ($locationType['COLUMN_TYPE'] ?? '');
foreach (["'zone'", "'aisle'", "'rack'", "'bin'"] as $locationKind) {
    if (!str_contains($locationEnum, $locationKind)) {
        throw new RuntimeException('Warehouse location enum is missing ' . $locationKind . '.');
    }
}
$location = $apps->query(
    'SELECT id, organization_id, organization_unit_id
     FROM inventory_locations
     WHERE organization_id = 2
       AND organization_unit_id = 3
       AND is_active = 1
     ORDER BY id ASC
     LIMIT 1'
)->getRowArray();

if ($location === null) {
    $locationInserted = $apps->table('inventory_locations')->insert([
        'organization_id' => 2,
        'organization_unit_id' => 3,
        'location_code' => 'CI-INV-SMOKE',
        'location_name' => 'CI Inventory Smoke Test',
        'location_type' => 'warehouse',
        'is_default' => 0,
        'is_active' => 1,
        'notes' => 'Temporary row for isolated inventory CI smoke test.',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    if (!$locationInserted) {
        throw new RuntimeException('Unable to create the isolated CI inventory test location.');
    }

    $location = $apps->query(
        'SELECT id, organization_id, organization_unit_id
         FROM inventory_locations
         WHERE organization_id = 2
           AND organization_unit_id = 3
           AND location_code = ?',
        ['CI-INV-SMOKE']
    )->getRowArray();
}

$product = $location === null
    ? null
    : $apps->query(
        'SELECT p.id
         FROM products p
         LEFT JOIN inventory_balances ib
           ON ib.product_id = p.id
          AND ib.organization_id = ?
          AND ib.organization_unit_id = ?
          AND ib.location_id = ?
          AND ib.batch_id IS NULL
         LEFT JOIN inventory_layers il
           ON il.product_id = p.id
          AND il.organization_id = ?
          AND il.organization_unit_id = ?
          AND il.location_id = ?
          AND il.batch_id IS NULL
         WHERE ib.id IS NULL
           AND il.id IS NULL
         ORDER BY p.id ASC
         LIMIT 1',
        [
            (int) $location['organization_id'],
            (int) $location['organization_unit_id'],
            (int) $location['id'],
            (int) $location['organization_id'],
            (int) $location['organization_unit_id'],
            (int) $location['id'],
        ]
    )->getRowArray();

if ($location === null || $product === null) {
    throw new RuntimeException('Inventory smoke test requires one active location and one product without a non-lot balance.');
}

$inventory = new Modules\Inventory\Services\InventoryBalanceService($apps);
$organizationId = (int) $location['organization_id'];
$unitId = (int) $location['organization_unit_id'];
$locationId = (int) $location['id'];
$productId = (int) $product['id'];

try {
    $inventory->receiveInventory(
        $organizationId,
        $unitId,
        $locationId,
        $productId,
        null,
        3,
        10,
        '2026-01-01 08:00:00'
    );
} catch (Throwable $exception) {
    throw new RuntimeException(
        'Initial inventory receipt failed. Database error: '
        . json_encode($apps->error(), JSON_UNESCAPED_UNICODE)
        . '. Last query: ' . (string) $apps->getLastQuery()
        . '. Original: ' . $exception->getMessage(),
        0,
        $exception
    );
}
$inventory->receiveInventory(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    4,
    20,
    '2026-02-01 08:00:00'
);

$consumed = $inventory->consumeInventory(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    5,
    Modules\Inventory\Services\InventoryBalanceService::METHOD_FIFO
);
$consumedCost = array_sum(array_column($consumed, 'total_cost'));

if (count($consumed) !== 2 || abs($consumedCost - 70) > 0.0005) {
    throw new RuntimeException('FIFO smoke test failed: expected 3 units at 10 and 2 units at 20.');
}

$inventory->syncBatchBalance(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    4,
    30
);
$inventory->syncBatchBalance(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    1,
    30
);

$balance = $apps->query(
    'SELECT quantity_on_hand, quantity_available
     FROM inventory_balances
     WHERE organization_id = ?
       AND organization_unit_id = ?
       AND location_id = ?
       AND product_id = ?
       AND batch_id IS NULL',
    [$organizationId, $unitId, $locationId, $productId]
)->getRowArray();
$layerState = $apps->query(
    'SELECT COALESCE(SUM(quantity_on_hand), 0) AS quantity,
            COALESCE(SUM(quantity_on_hand * unit_cost), 0) AS value
     FROM inventory_layers
     WHERE organization_id = ?
       AND organization_unit_id = ?
       AND location_id = ?
       AND product_id = ?
       AND batch_id IS NULL',
    [$organizationId, $unitId, $locationId, $productId]
)->getRowArray();

if (
    $balance === null
    || abs((float) $balance['quantity_on_hand'] - 1) > 0.0005
    || abs((float) $balance['quantity_available'] - 1) > 0.0005
    || abs((float) $layerState['quantity'] - 1) > 0.0005
    || abs((float) $layerState['value'] - 30) > 0.0005
) {
    throw new RuntimeException('Inventory balance/cost-layer reconciliation smoke test failed.');
}

$rejectedNegativeBalance = false;
try {
    $result = $apps->query(
        'UPDATE inventory_balances
         SET quantity_on_hand = -1, quantity_available = -1
         WHERE organization_id = ?
           AND organization_unit_id = ?
           AND location_id = ?
           AND product_id = ?
           AND batch_id IS NULL',
        [$organizationId, $unitId, $locationId, $productId]
    );
    $rejectedNegativeBalance = $result === false;
} catch (Throwable $exception) {
    $rejectedNegativeBalance = true;
}

if (!$rejectedNegativeBalance) {
    throw new RuntimeException('Inventory CHECK constraint did not reject negative stock.');
}

// Verify moving weighted-average receipt costing and issue valuation on the same
// non-lot identity after the FIFO and stock-opname reconciliation checks.
$inventory->receiveInventory(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    3,
    10,
    '2026-03-01 08:00:00'
);
$inventory->receiveInventory(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    4,
    20,
    '2026-04-01 08:00:00'
);

$weightedBalance = $apps->query(
    'SELECT quantity_on_hand, quantity_available, unit_cost
     FROM inventory_balances
     WHERE organization_id = ?
       AND organization_unit_id = ?
       AND location_id = ?
       AND product_id = ?
       AND batch_id IS NULL',
    [$organizationId, $unitId, $locationId, $productId]
)->getRowArray();

if (
    $weightedBalance === null
    || abs((float) $weightedBalance['quantity_on_hand'] - 8) > 0.0005
    || abs((float) $weightedBalance['unit_cost'] - 17.5) > 0.0005
) {
    throw new RuntimeException('Weighted-average receipt smoke test failed: expected 8 units at average cost 17.5.');
}

$weightedConsumed = $inventory->consumeInventory(
    $organizationId,
    $unitId,
    $locationId,
    $productId,
    null,
    2,
    \Modules\Inventory\Services\InventoryBalanceService::METHOD_FIFO,
    'weighted_average'
);
$weightedConsumedCost = array_sum(array_column($weightedConsumed, 'total_cost'));

$weightedAfterIssue = $apps->query(
    'SELECT quantity_on_hand, quantity_available, unit_cost
     FROM inventory_balances
     WHERE organization_id = ?
       AND organization_unit_id = ?
       AND location_id = ?
       AND product_id = ?
       AND batch_id IS NULL',
    [$organizationId, $unitId, $locationId, $productId]
)->getRowArray();

if (
    abs($weightedConsumedCost - 35) > 0.0005
    || $weightedAfterIssue === null
    || abs((float) $weightedAfterIssue['quantity_on_hand'] - 6) > 0.0005
    || abs((float) $weightedAfterIssue['unit_cost'] - 17.5) > 0.0005
) {
    throw new RuntimeException('Weighted-average issue smoke test failed: expected 2 units at 17.5 and 6 units remaining.');
}

echo "Generic inventory migrations, non-lot FIFO, weighted-average costing/layer reconciliation, and CHECK constraint smoke tests passed.\n";
