<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class HardenPrintTemplatesForPos extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        if (!$apps->tableExists('print_templates')) {
            return;
        }

        if (!$apps->fieldExists('organization_id', 'print_templates')) {
            $apps->query('ALTER TABLE print_templates ADD COLUMN organization_id BIGINT UNSIGNED NULL AFTER id');
        }
        if (!$apps->fieldExists('is_default', 'print_templates')) {
            $apps->query('ALTER TABLE print_templates ADD COLUMN is_default TINYINT(1) NOT NULL DEFAULT 0 AFTER design_json');
        }
        if (!$apps->fieldExists('is_active', 'print_templates')) {
            $apps->query('ALTER TABLE print_templates ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_default');
        }
        if (!$apps->fieldExists('updated_by', 'print_templates')) {
            $apps->query('ALTER TABLE print_templates ADD COLUMN updated_by BIGINT UNSIGNED NULL AFTER created_by');
        }
        if (!$apps->fieldExists('default_organization_id', 'print_templates')) {
            $apps->query("ALTER TABLE print_templates ADD COLUMN default_organization_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN is_default = 1 THEN organization_id ELSE NULL END) STORED");
        }

        $index = $apps->query("SHOW INDEX FROM print_templates WHERE Key_name = 'uq_print_templates_org_default'")->getRowArray();
        if (!$index) {
            $apps->query('ALTER TABLE print_templates ADD UNIQUE KEY uq_print_templates_org_default (default_organization_id, type)');
        }
        $index = $apps->query("SHOW INDEX FROM print_templates WHERE Key_name = 'idx_print_templates_org_type_active'")->getRowArray();
        if (!$index) {
            $apps->query('ALTER TABLE print_templates ADD KEY idx_print_templates_org_type_active (organization_id, type, is_active)');
        }

        // Legacy templates remain shared/read-only until explicitly cloned into an organization.
        $apps->query('UPDATE print_templates SET is_default = 0 WHERE organization_id IS NULL');
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        if (!$apps->tableExists('print_templates')) {
            return;
        }

        foreach ([
            'uq_print_templates_org_default' => 'DROP INDEX uq_print_templates_org_default',
            'idx_print_templates_org_type_active' => 'DROP INDEX idx_print_templates_org_type_active',
        ] as $name => $sql) {
            if ($apps->query('SHOW INDEX FROM print_templates WHERE Key_name = ?', [$name])->getRowArray()) {
                $apps->query('ALTER TABLE print_templates ' . $sql);
            }
        }

        foreach (['default_organization_id', 'updated_by', 'is_active', 'is_default', 'organization_id'] as $field) {
            if ($apps->fieldExists($field, 'print_templates')) {
                $apps->query('ALTER TABLE print_templates DROP COLUMN ' . $field);
            }
        }
    }
}
