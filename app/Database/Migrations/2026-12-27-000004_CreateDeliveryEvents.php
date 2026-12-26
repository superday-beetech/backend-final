<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreateDeliveryEvents extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("CREATE TABLE IF NOT EXISTS delivery_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            delivery_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(24) NOT NULL,
            from_status VARCHAR(20) NULL,
            to_status VARCHAR(20) NOT NULL,
            actor_id BIGINT UNSIGNED NOT NULL,
            notes TEXT NULL,
            metadata JSON NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_delivery_event_history (organization_id, organization_unit_id, delivery_id, id),
            KEY idx_delivery_event_action (organization_id, organization_unit_id, action, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $this->db->query('DROP TABLE IF EXISTS delivery_events');
    }
}
