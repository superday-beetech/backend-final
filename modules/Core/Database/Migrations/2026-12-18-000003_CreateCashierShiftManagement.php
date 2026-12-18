<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreateCashierShiftManagement extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("
            CREATE TABLE IF NOT EXISTS cashier_shifts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                cashier_user_id BIGINT UNSIGNED NOT NULL,
                shift_number VARCHAR(50) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'open',
                opened_at DATETIME NOT NULL,
                opening_cash DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                closed_at DATETIME NULL,
                closing_cash DECIMAL(18,2) NULL,
                expected_cash DECIMAL(18,2) NULL,
                cash_difference DECIMAL(18,2) NULL,
                total_cash_in DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                total_cash_out DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                total_non_cash_in DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                total_non_cash_out DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                opening_note VARCHAR(500) NULL,
                closing_note VARCHAR(500) NULL,
                opened_by BIGINT UNSIGNED NOT NULL,
                closed_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                active_cashier_user_id BIGINT UNSIGNED GENERATED ALWAYS AS
                    (CASE WHEN status = 'open' THEN cashier_user_id ELSE NULL END) STORED,
                PRIMARY KEY (id),
                UNIQUE KEY uq_cashier_shift_number (organization_id, organization_unit_id, shift_number),
                UNIQUE KEY uq_cashier_active_shift (organization_id, organization_unit_id, active_cashier_user_id),
                KEY idx_cashier_shift_date (organization_id, organization_unit_id, opened_at),
                KEY idx_cashier_shift_cashier (cashier_user_id, opened_at),
                KEY idx_cashier_shift_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        foreach ([
            'sales' => 'cashier_shift_id BIGINT UNSIGNED NULL AFTER organization_unit_id',
            'cash_transactions' => 'cashier_shift_id BIGINT UNSIGNED NULL AFTER organization_unit_id',
            'expenses' => 'cashier_shift_id BIGINT UNSIGNED NULL AFTER organization_unit_id',
            'customer_payments' => 'cashier_shift_id BIGINT UNSIGNED NULL AFTER organization_unit_id',
        ] as $table => $column) {
            if (!$apps->tableExists($table)) {
                continue;
            }
            if (!$apps->fieldExists('cashier_shift_id', $table)) {
                $apps->query("ALTER TABLE {$table} ADD COLUMN {$column}");
            }
            $indexName = "idx_{$table}_cashier_shift";
            $index = $apps->query("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName])->getRowArray();
            if (!$index) {
                $apps->query("ALTER TABLE {$table} ADD INDEX {$indexName} (cashier_shift_id)");
            }
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        foreach (['sales', 'cash_transactions', 'expenses', 'customer_payments'] as $table) {
            if (!$apps->tableExists($table) || !$apps->fieldExists('cashier_shift_id', $table)) {
                continue;
            }
            $indexName = "idx_{$table}_cashier_shift";
            $index = $apps->query("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName])->getRowArray();
            if ($index) {
                $apps->query("ALTER TABLE {$table} DROP INDEX {$indexName}");
            }
            $apps->query("ALTER TABLE {$table} DROP COLUMN cashier_shift_id");
        }
        $apps->query('DROP TABLE IF EXISTS cashier_shifts');
    }
}
