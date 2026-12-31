<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateOrganizationScopedRbac extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS core_organization_roles (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            code VARCHAR(80) NOT NULL,
            name VARCHAR(150) NOT NULL,
            description VARCHAR(500) DEFAULT NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_core_org_role_code (organization_id, code),
            UNIQUE KEY uq_core_org_role_pair (organization_id, id),
            KEY idx_core_org_role_status (organization_id, status),
            CONSTRAINT fk_core_org_role_org FOREIGN KEY (organization_id) REFERENCES core_organizations (id) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS core_organization_role_permissions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            role_id BIGINT UNSIGNED NOT NULL,
            permission_id INT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_core_org_role_permission (role_id, permission_id),
            KEY idx_core_org_role_permissions_org (organization_id, role_id),
            KEY idx_core_org_role_permissions_permission (permission_id),
            CONSTRAINT fk_core_org_role_permissions_role FOREIGN KEY (organization_id, role_id) REFERENCES core_organization_roles (organization_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_core_org_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES auth_permissions (id) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS core_organization_membership_roles (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            membership_id BIGINT UNSIGNED NOT NULL,
            role_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_core_membership_role (membership_id, role_id),
            KEY idx_core_membership_roles_org_role (organization_id, role_id),
            CONSTRAINT fk_core_membership_roles_membership FOREIGN KEY (organization_id, membership_id) REFERENCES core_organization_memberships (organization_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_core_membership_roles_role FOREIGN KEY (organization_id, role_id) REFERENCES core_organization_roles (organization_id, id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS core_organization_membership_roles');
        $this->db->query('DROP TABLE IF EXISTS core_organization_role_permissions');
        $this->db->query('DROP TABLE IF EXISTS core_organization_roles');
    }
}
