<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateOrganizationUnitTypes extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS core_organization_unit_types (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED DEFAULT NULL,
            scope_key BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(organization_id, 0)) STORED,
            code VARCHAR(50) NOT NULL,
            name VARCHAR(100) NOT NULL,
            description VARCHAR(255) DEFAULT NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            deleted_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_core_unit_type_scope_code (scope_key, code),
            KEY idx_core_unit_type_org_status (organization_id, status),
            KEY idx_core_unit_type_system_status (is_system, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $defaults = [
            ['head_office', 'Kantor Pusat', 'Pusat pengelolaan organisasi.', 10],
            ['branch', 'Cabang', 'Cabang atau kantor wilayah.', 20],
            ['division', 'Divisi', 'Kelompok fungsi strategis.', 30],
            ['department', 'Departemen', 'Departemen dalam organisasi.', 40],
            ['section', 'Bagian', 'Bagian atau subdepartemen.', 50],
            ['business_unit', 'Unit Usaha', 'Unit yang menjalankan lini usaha.', 60],
            ['project', 'Proyek', 'Unit sementara berbasis proyek.', 70],
            ['other', 'Lainnya', 'Jenis struktur organisasi lainnya.', 90],
        ];

        foreach ($defaults as [$code, $name, $description, $sortOrder]) {
            $this->db->query(
                'INSERT INTO core_organization_unit_types
                    (organization_id, code, name, description, is_system, status, sort_order)
                 VALUES (NULL, ?, ?, ?, 1, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    name = VALUES(name),
                    description = VALUES(description),
                    is_system = 1,
                    status = IF(status = ?, status, VALUES(status)),
                    sort_order = VALUES(sort_order)',
                [$code, $name, $description, 'active', $sortOrder, 'inactive']
            );
        }
    }

    public function down(): void
    {
        // Non-destructive: unit records may reference these type codes.
    }
}
