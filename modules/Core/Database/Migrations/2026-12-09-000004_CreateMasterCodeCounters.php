<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Persistent counters for human-readable Master data codes.
 *
 * This table belongs to cakra_apps and is intentionally separate from
 * core_document_number_counters in the identity database.
 */
final class CreateMasterCodeCounters extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("
            CREATE TABLE IF NOT EXISTS master_code_counters (
                entity_type VARCHAR(40) NOT NULL,
                last_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (entity_type)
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
