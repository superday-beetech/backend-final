<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Keeps legacy/global ACN custom settings valid while enforcing unique scope
 * keys for global, organization, and unit rows.
 *
 * Both settings tables live in the primary cakra database.
 */
final class AllowGlobalCustomSettings extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('tbl_settings')) {
            throw new RuntimeException('Tabel tbl_settings tidak ditemukan pada database cakra.');
        }

        $this->assertNoRows(
            'SELECT COUNT(*) AS total
             FROM tbl_settings
             WHERE organization_id IS NULL AND unit_id IS NOT NULL',
            'Setting dengan unit_id wajib memiliki organization_id.'
        );

        $this->assertNoRows(
            'SELECT COUNT(*) AS total
             FROM tbl_settings s
             LEFT JOIN core_organizations o ON o.id = s.organization_id
             WHERE s.organization_id IS NOT NULL AND o.id IS NULL',
            'Ditemukan organization_id yang tidak memiliki organisasi.'
        );

        $this->assertNoRows(
            'SELECT COUNT(*) AS total
             FROM tbl_settings s
             LEFT JOIN core_organization_units u
               ON u.id = s.unit_id AND u.organization_id = s.organization_id
             WHERE s.unit_id IS NOT NULL AND u.id IS NULL',
            'Ditemukan unit yang tidak sesuai dengan organisasinya.'
        );

        $this->assertNoRows(
            'SELECT COUNT(*) AS total
             FROM (
                 SELECT COALESCE(organization_id, 0) AS organization_scope,
                        COALESCE(unit_id, 0) AS unit_scope,
                        name
                 FROM tbl_settings
                 WHERE deleted = 0
                 GROUP BY COALESCE(organization_id, 0), COALESCE(unit_id, 0), name
                 HAVING COUNT(*) > 1
             ) duplicates',
            'Ditemukan duplikasi setting aktif pada scope yang sama.'
        );

        $this->db->query(
            'ALTER TABLE tbl_settings
             MODIFY organization_id BIGINT UNSIGNED NULL,
             MODIFY unit_id BIGINT UNSIGNED NULL'
        );

        if (!$this->columnExists('organization_scope_id')) {
            $this->db->query(
                'ALTER TABLE tbl_settings
                 ADD COLUMN organization_scope_id BIGINT UNSIGNED
                 GENERATED ALWAYS AS (
                     CASE WHEN deleted = 0 THEN IFNULL(organization_id, 0) ELSE NULL END
                 ) STORED'
            );
        }

        if (!$this->columnExists('unit_scope_id')) {
            $this->db->query(
                'ALTER TABLE tbl_settings
                 ADD COLUMN unit_scope_id BIGINT UNSIGNED
                 GENERATED ALWAYS AS (
                     CASE WHEN deleted = 0 THEN IFNULL(unit_id, 0) ELSE NULL END
                 ) STORED'
            );
        }

        $this->dropIndexIfExists('uq_settings_org_unit_name');

        $this->addIndex(
            'uq_settings_org_unit_name',
            'UNIQUE KEY uq_settings_org_unit_name
             (organization_scope_id, unit_scope_id, name)'
        );

        if (!$this->indexExists('idx_settings_org_type')) {
            $this->db->query(
                'ALTER TABLE tbl_settings
                 ADD KEY idx_settings_org_type (organization_id, type, deleted)'
            );
        }
    }

    public function down(): void
    {
        // Global custom settings are valid application data; do not risk
        // making organization_id NOT NULL or invalidating existing rows.
    }

    private function columnExists(string $column): bool
    {
        return $this->db->fieldExists($column, 'tbl_settings');
    }

    private function indexExists(string $index): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?',
            ['tbl_settings', $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function dropIndexIfExists(string $index): void
    {
        if ($this->indexExists($index)) {
            $this->db->query("ALTER TABLE tbl_settings DROP INDEX `{$index}`");
        }
    }

    private function addIndex(string $index, string $definition): void
    {
        if (!$this->indexExists($index)) {
            $this->db->query("ALTER TABLE tbl_settings ADD {$definition}");
        }
    }

    private function assertNoRows(string $sql, string $message): void
    {
        $row = $this->db->query($sql)->getRowArray();
        if ((int) ($row['total'] ?? 0) > 0) {
            throw new RuntimeException($message);
        }
    }
}
