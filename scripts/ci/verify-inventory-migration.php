<?php

declare(strict_types=1);

define('FCPATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require FCPATH . 'app/Config/Paths.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development');
}

CodeIgniter\Boot::bootConsole($pathsConfig);

// Composer intentionally excludes migration classes from optimized classmaps.
require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-12-000007_GeneralizeInventoryLedger.php';

$migration = new Modules\Core\Database\Migrations\GeneralizeInventoryLedger();
$migration->up();

echo "Generic inventory ledger migration completed.\n";
