<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Backfill account_type_id dari account_type string lama.
 *
 * Strategi:
 * 1. Cek apakah ada baris dengan account_type yang tidak match di account_types.
 * 2. Kalau ada, buat laporan (log) dan JANGAN lanjut.
 * 3. Kalau semua match, lakukan UPDATE join.
 * 4. Verifikasi tidak ada yang NULL.
 */
final class BackfillAccountTypeIdOnChartOfAccounts extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        // Defensive repair for installations that recorded an older account
        // type seed before contra_revenue existed. The dedicated
        // AddContraRevenueAccountType migration runs before this backfill in
        // the current sequence; this upsert also makes the backfill safe when
        // migrating from legacy installations with stale reference data.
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

        // 1. Cek mismatch — account_type yang tidak ada di account_types
        $mismatch = $apps->query(
            "SELECT DISTINCT coa.account_type
             FROM chart_of_accounts coa
             LEFT JOIN account_types at ON BINARY at.code = BINARY coa.account_type
             WHERE at.id IS NULL
               AND coa.account_type IS NOT NULL
               AND coa.account_type <> ''"
        )->getResultArray();

        if ($mismatch !== []) {
            $types = array_column($mismatch, 'account_type');
            log_message(
                'critical',
                'BackfillAccountTypeId: account_type tidak dikenal: '
                    . implode(', ', $types)
                    . '. Tambahkan ke account_types dulu.'
            );

            throw new \RuntimeException(
                'Tidak bisa backfill: ada account_type yang tidak terdaftar di account_types: '
                    . implode(', ', $types)
            );
        }

        // 2. Backfill — hanya baris yang belum punya account_type_id
        $apps->query(
            "UPDATE chart_of_accounts coa
             INNER JOIN account_types at ON BINARY at.code = BINARY coa.account_type
             SET coa.account_type_id = at.id
             WHERE coa.account_type_id IS NULL
               AND coa.account_type IS NOT NULL
               AND coa.account_type <> ''"
        );

        // 3. Verifikasi: tidak boleh ada baris dengan account_type terisi tapi account_type_id NULL
        $remaining = $apps->query(
            "SELECT COUNT(*) AS c
             FROM chart_of_accounts
             WHERE account_type_id IS NULL
               AND account_type IS NOT NULL
               AND account_type <> ''"
        )->getRowArray();

        if ((int) ($remaining['c'] ?? 0) > 0) {
            throw new \RuntimeException(
                'Backfill gagal: masih ada ' . $remaining['c']
                    . ' baris chart_of_accounts dengan account_type_id NULL.'
            );
        }

        log_message(
            'info',
            'BackfillAccountTypeId: sukses. Semua baris chart_of_accounts '
                . 'sudah punya account_type_id.'
        );
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        // Reset — hanya aman kalau belum ada FK dari tabel lain.
        $apps->query(
            "UPDATE chart_of_accounts SET account_type_id = NULL"
        );
    }
}
