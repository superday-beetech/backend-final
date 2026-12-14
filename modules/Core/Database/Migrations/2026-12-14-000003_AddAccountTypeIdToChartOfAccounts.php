<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Tambah kolom account_type_id (nullable) di chart_of_accounts.
 *
 * Nullable dulu supaya migration ini aman dijalankan
 * sebelum backfill (Migration 4).
 */
final class AddAccountTypeIdToChartOfAccounts extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        // Cek kolom sudah ada (idempotent)
        $exists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND COLUMN_NAME = 'account_type_id'"
        )->getRowArray();

        if ((int) ($exists['c'] ?? 0) > 0) {
            return; // sudah ada
        }

        $apps->query(
            "ALTER TABLE chart_of_accounts
             ADD COLUMN account_type_id TINYINT UNSIGNED NULL
                AFTER account_type"
        );
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        $exists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND COLUMN_NAME = 'account_type_id'"
        )->getRowArray();

        if ((int) ($exists['c'] ?? 0) === 0) {
            return;
        }

        $apps->query(
            "ALTER TABLE chart_of_accounts DROP COLUMN account_type_id"
        );
    }
}
