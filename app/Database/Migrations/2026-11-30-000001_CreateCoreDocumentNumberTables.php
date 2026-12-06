<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateCoreDocumentNumberTables extends Migration
{
    public function up(): void
    {
        $this->db->query("
            CREATE TABLE IF NOT EXISTS core_document_number_types (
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

        $this->db->query("
            CREATE TABLE IF NOT EXISTS core_document_number_counters (
                document_type VARCHAR(30) NOT NULL,
                date_key CHAR(8) NOT NULL,
                location_code VARCHAR(20) NOT NULL,
                next_number INT UNSIGNED NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,

                PRIMARY KEY (
                    document_type,
                    date_key,
                    location_code
                ),

                KEY idx_document_number_counter_date (date_key),

                CONSTRAINT fk_document_number_counter_type
                    FOREIGN KEY (document_type)
                    REFERENCES core_document_number_types (document_type)
                    ON UPDATE CASCADE
                    ON DELETE RESTRICT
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
            $this->db->query(
                'INSERT IGNORE INTO core_document_number_types
                    (document_type, prefix, is_active, created_at, updated_at)
                 VALUES (?, ?, 1, ?, ?)',
                [$type, $prefix, $now, $now]
            );
        }
    }

    public function down(): void
    {
        $this->db->query(
            'DROP TABLE IF EXISTS core_document_number_counters'
        );

        $this->db->query(
            'DROP TABLE IF EXISTS core_document_number_types'
        );
    }
}
