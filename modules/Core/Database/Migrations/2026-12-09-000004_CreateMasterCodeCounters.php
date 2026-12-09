<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Persistent counters for human-readable Master data codes.
 * This table belongs to cakra_apps and is separate from document numbering.
 */
final class CreateMasterCodeCounters extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("
            CREATE TABLE IF NOT EXISTS master_code_counters (
                entity_type VARCHAR(40) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                last_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (entity_type, organization_id)
            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query('DROP TABLE IF EXISTS master_code_counters');
    }
}
