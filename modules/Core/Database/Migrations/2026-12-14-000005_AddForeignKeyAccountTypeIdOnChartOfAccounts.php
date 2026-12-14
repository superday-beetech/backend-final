<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Finalisasi:
 * 1. Ubah account_type_id jadi NOT NULL (setelah backfill sukses).
 * 2. Tambah FK ke account_types.
 *
 * TIDAK menghapus kolom account_type dan normal_balance lama
 * untuk backward compatibility. Bisa dihapus di migration terpisah
 * setelah aplikasi migrasi penuh ke account_type_id.
 */
final class AddForeignKeyAccountTypeIdOnChartOfAccounts extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        // 1. Cek apakah masih ada NULL (jaring pengaman)
        $nullCount = $apps->query(
            "SELECT COUNT(*) AS c
             FROM chart_of_accounts
             WHERE account_type_id IS NULL"
        )->getRowArray();

        if ((int) ($nullCount['c'] ?? 0) > 0) {
            throw new \RuntimeException(
                'Tidak bisa ubah account_type_id jadi NOT NULL: masih ada '
                    . $nullCount['c'] . ' baris dengan account_type_id NULL. '
                    . 'Jalankan BackfillAccountTypeIdOnChartOfAccounts dulu.'
            );
        }

        // 2. Ubah jadi NOT NULL
        $apps->query(
            "ALTER TABLE chart_of_accounts
             MODIFY COLUMN account_type_id TINYINT UNSIGNED NOT NULL"
        );

        // 3. Tambah FK (cek dulu apakah sudah ada)
        $fkExists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND CONSTRAINT_NAME = 'fk_coa_account_type'
               AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        )->getRowArray();

        if ((int) ($fkExists['c'] ?? 0) === 0) {
            $apps->query(
                "ALTER TABLE chart_of_accounts
                 ADD CONSTRAINT fk_coa_account_type
                 FOREIGN KEY (account_type_id) REFERENCES account_types(id)
                 ON UPDATE CASCADE ON DELETE RESTRICT"
            );
        }

        // 4. (Opsional) Index untuk query "COA per tipe"
        $idxExists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND INDEX_NAME = 'idx_coa_account_type'"
        )->getRowArray();

        if ((int) ($idxExists['c'] ?? 0) === 0) {
            $apps->query(
                "ALTER TABLE chart_of_accounts
                 ADD KEY idx_coa_account_type (organization_id, account_type_id, is_active)"
            );
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        // Drop FK
        $fkExists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND CONSTRAINT_NAME = 'fk_coa_account_type'
               AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        )->getRowArray();

        if ((int) ($fkExists['c'] ?? 0) > 0) {
            $apps->query(
                "ALTER TABLE chart_of_accounts DROP FOREIGN KEY fk_coa_account_type"
            );
        }

        // Drop index
        $idxExists = $apps->query(
            "SELECT COUNT(*) AS c
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'chart_of_accounts'
               AND INDEX_NAME = 'idx_coa_account_type'"
        )->getRowArray();

        if ((int) ($idxExists['c'] ?? 0) > 0) {
            $apps->query(
                "ALTER TABLE chart_of_accounts DROP KEY idx_coa_account_type"
            );
        }

        // Kembalikan ke NULLABLE (tidak menghapus data)
        $apps->query(
            "ALTER TABLE chart_of_accounts
             MODIFY COLUMN account_type_id TINYINT UNSIGNED NULL"
        );
    }
}
