<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/Config/Paths.php';

$paths = new Config\Paths();
require_once $paths->systemDirectory . '/Boot.php';

CodeIgniter\Boot::bootTest($paths);
