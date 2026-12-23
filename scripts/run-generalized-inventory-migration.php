<?php

declare(strict_types=1);

/**
 * Run the generic inventory ledger migration against the configured
 * cakra (core) and cakra_apps (business) databases.
 *
 * Back up both databases before running this script.
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
chdir(FCPATH);

defined('SUPPORTPATH') || define('SUPPORTPATH', FCPATH . 'tests' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR);

require FCPATH . 'app/Config/Paths.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development');
}

CodeIgniter\Boot::bootConsole($pathsConfig);

$core = Config\Database::connect();
$apps = Config\Database::connect('apps');

$coreDatabase = $core->getDatabase();
$appsDatabase = $apps->getDatabase();

if ($coreDatabase !== 'cakra' || $appsDatabase !== 'cakra_apps') {
    throw new RuntimeException(
        'Database target mismatch. Expected cakra and cakra_apps; got '
        . $coreDatabase . ' and ' . $appsDatabase . '.'
    );
}

if (!$core->tableExists('tbl_settings')) {
    throw new RuntimeException('Core database cakra.tbl_settings was not found.');
}

foreach (['products', 'product_batches', 'inventory_balances', 'inventory_locations'] as $table) {
    if (!$apps->tableExists($table)) {
        throw new RuntimeException('Business database cakra_apps.' . $table . ' was not found.');
    }
}

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000011_AddInventoryTransferDestinationUnit.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000012_GeneralizeInventoryLedger.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-14-000014_EnforceInventoryBalanceInvariants.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000001_CreateInventoryAdjustments.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000002_AddInventoryLocationHierarchy.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000003_ExpandInventoryLocationTypes.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-19-000004_AddStockAdjustmentCancellationAudit.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-20-000001_EnsureInventoryBatchScopeProcedure.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000001_AddNonStockPurchaseInvoiceLines.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000002_ExpandReceiptCostPrecision.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000003_ExpandPurchaseInvoiceQuantityPrecision.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000004_CreatePurchaseReturnInvoiceCredits.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000005_AddSupplierPaymentIdempotencyKey.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000006_AddSupplierPaymentVoidLifecycle.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000007_AddGoodsReceiptReversalSources.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000008_AddSupplierPaymentAllocationVoidAudit.php';

echo "Target databases: cakra + cakra_apps\n";
echo "Applying generic inventory transfer and ledger migrations...\n";

(new Modules\Core\Database\Migrations\AddNonStockPurchaseInvoiceLines())->up();
(new Modules\Core\Database\Migrations\AddNonStockPurchaseInvoiceLines())->up(); // Verify canonical and repeat-run idempotence.
(new Modules\Core\Database\Migrations\ExpandReceiptCostPrecision())->up();
(new Modules\Core\Database\Migrations\ExpandPurchaseInvoiceQuantityPrecision())->up();
(new Modules\Core\Database\Migrations\CreatePurchaseReturnInvoiceCredits())->up();
(new Modules\Core\Database\Migrations\AddSupplierPaymentIdempotencyKey())->up();
(new Modules\Core\Database\Migrations\AddSupplierPaymentVoidLifecycle())->up();
(new Modules\Core\Database\Migrations\AddInventoryTransferDestinationUnit())->up();
(new Modules\Core\Database\Migrations\GeneralizeInventoryLedger())->up();

// Simulate a legacy install: remove the dump's CHECK so this migration must create it.
$existingCheck = $apps->query(
    'SELECT CONSTRAINT_NAME
     FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND CONSTRAINT_NAME = ?
       AND CONSTRAINT_TYPE = "CHECK"',
    ['inventory_balances', 'chk_inventory_balances_quantity_invariant']
)->getRowArray();
if ($existingCheck !== null) {
    $apps->query('ALTER TABLE inventory_balances DROP CHECK chk_inventory_balances_quantity_invariant');
}
(new Modules\Core\Database\Migrations\EnforceInventoryBalanceInvariants())->up();
(new Modules\Core\Database\Migrations\CreateInventoryAdjustments())->up();
(new Modules\Core\Database\Migrations\AddInventoryLocationHierarchy())->up();
(new Modules\Core\Database\Migrations\ExpandInventoryLocationTypes())->up();
(new Modules\Core\Database\Migrations\AddStockAdjustmentCancellationAudit())->up();
(new Modules\Core\Database\Migrations\EnsureInventoryBatchScopeProcedure())->up();
(new Modules\Core\Database\Migrations\AddGoodsReceiptReversalSources())->up();
(new Modules\Core\Database\Migrations\AddSupplierPaymentAllocationVoidAudit())->up();

if (!$apps->tableExists('inventory_layers')) {
    throw new RuntimeException('Migration did not create inventory_layers.');
}

if (!$apps->fieldExists('batch_key', 'inventory_balances')) {
    throw new RuntimeException('Migration did not create inventory_balances.batch_key.');
}

echo "Generic inventory ledger migration completed successfully.\n";
