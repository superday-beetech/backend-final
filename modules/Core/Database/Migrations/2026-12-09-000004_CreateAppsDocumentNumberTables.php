<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Create document-number tables in the same database as operational data.
 *
 * Distribution and other operational services use the "apps" connection.
 * The counter must share that connection so allocation participates in the
 * document-creation transaction.
 */
final class CreateAppsDocumentNumberTables extends Migration
{
    public function up(): void
    {
        $db = Database::connect('apps');

        $db->query("
            CREATE TABLE IF NOT EXISTS document_number_types (
                document_type VARCHAR(30) NOT NULL,
                prefix VARCHAR(10) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (document_type),
                UNIQUE KEY uq_document_number_prefix (prefix)
            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci
        ");

        $db->query("
            CREATE TABLE IF NOT EXISTS document_number_counters (
                document_type VARCHAR(30) NOT NULL,
                date_key CHAR(8) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                organization_unit_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                location_code VARCHAR(20) NOT NULL DEFAULT '',
                next_number INT UNSIGNED NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (
                    document_type,
                    date_key,
                    organization_id,
                    organization_unit_id,
                    location_code
                ),
                KEY idx_document_number_counter_date (date_key),
                KEY idx_document_number_counter_scope (
                    organization_id,
                    organization_unit_id
                )
            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci
        ");

        $now = date('Y-m-d H:i:s');

        $types = [
            ['sales', 'POS'],
            ['inventory', 'INV'],
            ['procurement', 'PRC'],
            ['finance', 'FIN'],
            ['distribution', 'DST'],
        ];

        foreach ($types as [$type, $prefix]) {
            $db->query(
                'INSERT IGNORE INTO document_number_types
                    (document_type, prefix, is_active, created_at, updated_at)
                 VALUES (?, ?, 1, ?, ?)',
                [$type, $prefix, $now, $now]
            );
        }
    }

    /**
     * Keep counters and allocated numbers intact on rollback.
     */
    public function down(): void
    {
        // Intentionally non-destructive.
    }
}
