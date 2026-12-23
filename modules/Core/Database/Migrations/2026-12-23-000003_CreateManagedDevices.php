<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreateManagedDevices extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("CREATE TABLE IF NOT EXISTS managed_devices (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL,
            device_key_hash CHAR(64) NOT NULL,
            device_token_hash CHAR(64) NOT NULL,
            device_name VARCHAR(120) NOT NULL,
            device_type VARCHAR(24) NOT NULL DEFAULT 'workstation',
            platform VARCHAR(120) DEFAULT NULL,
            browser VARCHAR(120) DEFAULT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            capabilities JSON DEFAULT NULL,
            network JSON DEFAULT NULL,
            last_seen_at DATETIME DEFAULT NULL,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            blocked_by BIGINT UNSIGNED DEFAULT NULL,
            blocked_at DATETIME DEFAULT NULL,
            status_reason VARCHAR(255) DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_managed_device_key (organization_id, unit_id, device_key_hash),
            KEY idx_managed_device_status (organization_id, unit_id, status),
            KEY idx_managed_device_seen (organization_id, unit_id, last_seen_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $apps->query("CREATE TABLE IF NOT EXISTS managed_device_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            device_id BIGINT UNSIGNED NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL,
            actor_id BIGINT UNSIGNED DEFAULT NULL,
            event_type VARCHAR(40) NOT NULL,
            from_status VARCHAR(24) DEFAULT NULL,
            to_status VARCHAR(24) DEFAULT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_managed_device_event_scope (organization_id, unit_id, device_id, created_at),
            KEY idx_managed_device_event_type (organization_id, unit_id, event_type, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        // Retain device authorization and audit records on rollback.
    }
}
