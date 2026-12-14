<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Tabel master tipe akun termasuk kontra-pendapatan dengan saldo normal debit.
 *
 * Aditif: tidak mengubah chart_of_accounts.
 * Seed idempotent: bisa dijalankan berulang tanpa duplikasi.
 */
final class CreateAccountTypes extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query(
            "CREATE TABLE IF NOT EXISTS account_types (
                id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code VARCHAR(30) NOT NULL,
                name VARCHAR(100) NOT NULL,
                normal_balance VARCHAR(10) NOT NULL,
                description VARCHAR(255) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_account_type_code (code),
                KEY idx_account_type_active (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Seed idempotent — pakai ON DUPLICATE KEY UPDATE agar aman diulang.
        $apps->query(
            "INSERT INTO account_types
                (code, name, normal_balance, description, sort_order)
             VALUES
                ('asset',     'Aset',       'debit',  'Sumber daya yang dimiliki entitas', 1),
                ('liability', 'Liabilitas', 'credit', 'Kewajiban kepada pihak ketiga',     2),
                ('equity',    'Ekuitas',    'credit', 'Hak pemilik atas aset',             3),
                ('revenue',   'Pendapatan', 'credit', 'Arus masuk manfaat ekonomi',        4),
                ('contra_revenue', 'Kontra Pendapatan', 'debit', 'Pengurang pendapatan, seperti retur penjualan', 5),
                ('expense',   'Beban',      'debit',  'Arus keluar manfaat ekonomi',       6)
             ON DUPLICATE KEY UPDATE
                name           = VALUES(name),
                normal_balance = VALUES(normal_balance),
                description    = VALUES(description),
                sort_order     = VALUES(sort_order)"
        );
    }

    public function down(): void
    {
        // Tabel referensi master — TIDAK di-drop.
        // Sama seperti CreateAccountingCore: accounting history adalah bukti finansial.
    }
}
