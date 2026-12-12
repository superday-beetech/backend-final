<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$pathsConfig = new Config\Paths();
require $pathsConfig->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($pathsConfig);

$migration = new Modules\Core\Database\Migrations\GeneralizeInventoryLedger();
$migration->up();

echo "Generic inventory ledger migration completed.\n";
