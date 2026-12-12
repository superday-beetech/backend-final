<?php

declare(strict_types=1);

define('FCPATH', dirname(__DIR__, 2) . '/public/');
chdir(FCPATH);

require FCPATH . '../app/Config/Paths.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development');
}

CodeIgniter\Boot::bootConsole($pathsConfig);

$migration = new Modules\Core\Database\Migrations\GeneralizeInventoryLedger();
$migration->up();

echo "Generic inventory ledger migration completed.\n";
