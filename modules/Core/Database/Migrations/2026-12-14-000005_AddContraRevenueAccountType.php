<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Add contra-revenue as a first-class account type.
 *
 * This is separate from CreateAccountTypes because that migration may already
 * have been recorded by existing installations.
 */
final class AddContraRevenueAccountType extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query(
            "INSERT INTO account_types
                (code, name, normal_balance, description, sort_order, is_active)
             VALUES
                ('contra_revenue', 'Kontra Pendapatan', 'debit',
                 'Pengurang pendapatan, seperti retur penjualan', 5, 1)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                normal_balance = VALUES(normal_balance),
                description = VALUES(description),
                sort_order = VALUES(sort_order),
                is_active = 1"
        );

        $apps->query("UPDATE account_types SET sort_order = 6 WHERE code = 'expense'");
    }

    public function down(): void
    {
        // Keep reference data in place. Existing COA rows may reference it.
    }
}
