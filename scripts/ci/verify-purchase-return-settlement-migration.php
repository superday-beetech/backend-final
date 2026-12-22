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

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000004_CreatePurchaseReturnInvoiceCredits.php';
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-22-000009_TrackUninvoicedPurchaseReturnQuantity.php';

// Recreate the existing credit-allocation ledger before applying the new
// migration, matching the normal migration sequence on a fresh database.
(new Modules\Core\Database\Migrations\CreatePurchaseReturnInvoiceCredits())->up();
(new Modules\Core\Database\Migrations\TrackUninvoicedPurchaseReturnQuantity())->up();

$apps = Config\Database::connect('apps');
if (!$apps->fieldExists('uninvoiced_quantity_base', 'purchase_return_items')) {
    throw new RuntimeException('purchase_return_items.uninvoiced_quantity_base was not created.');
}
if (!$apps->tableExists('purchase_return_invoice_allocations')) {
    throw new RuntimeException('Existing purchase_return_invoice_allocations ledger is missing.');
}
if ($apps->tableExists('purchase_return_credits')) {
    throw new RuntimeException('Duplicate purchase_return_credits ledger must not be created.');
}

$unbackfilled = $apps->query(
    "SELECT COUNT(*) AS total
       FROM purchase_return_items pri
       INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
      WHERE pr.status = 'posted'
        AND pri.uninvoiced_quantity_base IS NULL"
)->getRowArray();

if ((int) ($unbackfilled['total'] ?? 0) > 0) {
    throw new RuntimeException('Existing posted purchase returns were not backfilled.');
}

$negative = $apps->query(
    "SELECT COUNT(*) AS total
       FROM purchase_return_items
      WHERE uninvoiced_quantity_base < 0"
)->getRowArray();
if ((int) ($negative['total'] ?? 0) > 0) {
    throw new RuntimeException('Backfilled uninvoiced return quantity cannot be negative.');
}

echo "Purchase return settlement migration and existing-ledger preservation verified on MySQL.\n";
