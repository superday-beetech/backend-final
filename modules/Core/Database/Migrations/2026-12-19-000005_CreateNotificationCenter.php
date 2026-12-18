<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Persistent in-app notification inbox, scoped to user and organization.
 */
final class CreateNotificationCenter extends Migration
{
    public function up(): void
    {
        $db = Database::connect('apps');
        $db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    organization_unit_id BIGINT UNSIGNED NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    category VARCHAR(64) NOT NULL,
    severity VARCHAR(16) NOT NULL DEFAULT 'info',
    title VARCHAR(180) NOT NULL,
    message VARCHAR(1000) NOT NULL,
    source_module VARCHAR(64) NOT NULL,
    action_url VARCHAR(500) NULL,
    entity_type VARCHAR(64) NULL,
    entity_id BIGINT UNSIGNED NULL,
    metadata JSON NULL,
    dedupe_key VARCHAR(191) NULL,
    read_at DATETIME NULL,
    archived_at DATETIME NULL,
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_recipient_dedupe (organization_id, recipient_user_id, dedupe_key),
    KEY idx_notifications_inbox (organization_id, recipient_user_id, archived_at, created_at),
    KEY idx_notifications_unread (organization_id, recipient_user_id, read_at, archived_at),
    KEY idx_notifications_unit (organization_id, organization_unit_id, recipient_user_id),
    KEY idx_notifications_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        // Inbox history is operational evidence; intentionally retain the table.
    }
}
