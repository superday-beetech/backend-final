<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/Config/Paths.php';

$paths = new Config\Paths();
$rootPath = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR;

defined('ROOTPATH') || define('ROOTPATH', $rootPath);
defined('FCPATH') || define('FCPATH', ROOTPATH . 'public' . DIRECTORY_SEPARATOR);
defined('APPPATH') || define('APPPATH', realpath($paths->appDirectory) . DIRECTORY_SEPARATOR);
defined('SYSTEMPATH') || define('SYSTEMPATH', realpath($paths->systemDirectory) . DIRECTORY_SEPARATOR);
defined('WRITEPATH') || define('WRITEPATH', realpath($paths->writableDirectory) . DIRECTORY_SEPARATOR);
defined('TESTPATH') || define('TESTPATH', realpath($paths->testsDirectory) . DIRECTORY_SEPARATOR);
defined('SUPPORTPATH') || define('SUPPORTPATH', TESTPATH . '_support' . DIRECTORY_SEPARATOR);
defined('ENVIRONMENT') || define('ENVIRONMENT', 'testing');

require_once $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootTest($paths);
