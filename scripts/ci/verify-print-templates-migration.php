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

$apps = Config\Database::connect('apps');
if (!$apps->tableExists('print_templates')) {
    throw new RuntimeException('Required print_templates table is missing.');
}

require_once FCPATH . 'modules/Core/Database/Migrations/2026-12-20-000002_HardenPrintTemplatesForPos.php';

$migration = new Modules\Core\Database\Migrations\HardenPrintTemplatesForPos();
$migration->up();
$migration->up(); // Migration must be safe to rerun.

foreach (['organization_id', 'is_default', 'is_active', 'updated_by', 'default_organization_id'] as $field) {
    if (!$apps->fieldExists($field, 'print_templates')) {
        throw new RuntimeException('print_templates.' . $field . ' was not created.');
    }
}

foreach (['uq_print_templates_org_default', 'idx_print_templates_org_type_active'] as $index) {
    $exists = $apps->query('SHOW INDEX FROM print_templates WHERE Key_name = ?', [$index])->getRowArray();
    if (!$exists) {
        throw new RuntimeException('Required print template index missing: ' . $index);
    }
}

$organizationId = 987654321;
$base = [
    'organization_id' => $organizationId,
    'name' => 'CI POS 80mm',
    'type' => 'pos',
    'paper_type' => '80mm',
    'paper_config' => json_encode(['type' => '80mm', 'width' => 80]),
    'design_json' => json_encode(['version' => 2, 'rows' => []]),
    'is_default' => 1,
    'is_active' => 1,
];
$apps->table('print_templates')->insert($base);
$firstId = (int) $apps->insertID();

$duplicateRejected = false;
try {
    $duplicateResult = $apps->table('print_templates')->insert(array_merge($base, ['name' => 'Duplicate default']));
    $duplicateRejected = $duplicateResult === false;
} catch (Throwable) {
    $duplicateRejected = true;
}
if (!$duplicateRejected) {
    throw new RuntimeException('Database allowed two default POS templates for the same organization.');
}

$apps->table('print_templates')->insert(array_merge($base, [
    'name' => 'Non-default POS',
    'is_default' => 0,
]));
$apps->table('print_templates')->where('organization_id', $organizationId)->delete();

echo "Print template migration and one-default-per-organization constraint verified on MySQL.\n";
