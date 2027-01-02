<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddAccountingPermissions extends Migration
{
    private const PERMISSIONS = [
        ['accounting.setup.view', 'Melihat konfigurasi dasar akuntansi.'],
        ['accounting.chart_of_accounts.view', 'Melihat daftar akun akuntansi.'],
        ['accounting.chart_of_accounts.create', 'Membuat akun akuntansi.'],
        ['accounting.account_mappings.view', 'Melihat pemetaan akun akuntansi.'],
        ['accounting.account_mappings.update', 'Mengubah pemetaan akun akuntansi.'],
        ['accounting.journals.view', 'Melihat jurnal dan detail jurnal.'],
        ['accounting.reports.view', 'Melihat buku besar, neraca saldo, laporan laba rugi, neraca, rekonsiliasi, dan laporan pajak.'],
        ['accounting.periods.close', 'Menutup periode akuntansi.'],
        ['accounting.backfill.run', 'Menjalankan backfill jurnal transaksi.'],
    ];

    private const ROUTES = [
        ['setup', 'accounting.setup.view'],
        ['chartOfAccounts', 'accounting.chart_of_accounts.view'],
        ['createAccount', 'accounting.chart_of_accounts.create'],
        ['accountMappings', 'accounting.account_mappings.view'],
        ['updateAccountMapping', 'accounting.account_mappings.update'],
        ['journalEntries', 'accounting.journals.view'],
        ['journalDetail', 'accounting.journals.view'],
        ['trialBalance', 'accounting.reports.view'],
        ['financialStatements', 'accounting.reports.view'],
        ['generalLedger', 'accounting.reports.view'],
        ['reconciliation', 'accounting.reports.view'],
        ['taxReport', 'accounting.reports.view'],
        ['closePeriod', 'accounting.periods.close'],
        ['backfillPurchaseCycle', 'accounting.backfill.run'],
        ['backfillSalesCycle', 'accounting.backfill.run'],
    ];

    public function up(): void
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            foreach (self::PERMISSIONS as [$name, $description]) {
                $existing = $db->table('auth_permissions')
                    ->select('id')
                    ->where('name', $name)
                    ->get()
                    ->getRowArray();

                if ($existing) {
                    $db->table('auth_permissions')
                        ->where('id', (int) $existing['id'])
                        ->update([
                            'description' => $description,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    continue;
                }

                $max = $db->table('auth_permissions')
                    ->selectMax('id', 'max_id')
                    ->get()
                    ->getRowArray();

                $db->table('auth_permissions')->insert([
                    'id' => (int) ($max['max_id'] ?? 0) + 1,
                    'name' => $name,
                    'description' => $description,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            foreach (self::ROUTES as [$method, $permission]) {
                $routes = $db->table('route_registry')
                    ->select('id')
                    ->where('module', 'Accounting')
                    ->where('controller', 'AccountingApiController')
                    ->where('method', $method)
                    ->get()
                    ->getResultArray();

                foreach ($routes as $route) {
                    $routeId = (int) $route['id'];
                    $exists = $db->table('route_registry_permissions')
                        ->where('route_id', $routeId)
                        ->where('permission', $permission)
                        ->countAllResults() > 0;

                    if ($exists) {
                        continue;
                    }

                    $max = $db->table('route_registry_permissions')
                        ->selectMax('id', 'max_id')
                        ->get()
                        ->getRowArray();

                    $db->table('route_registry_permissions')->insert([
                        'id' => (int) ($max['max_id'] ?? 0) + 1,
                        'route_id' => $routeId,
                        'permission' => $permission,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyimpan permission Accounting.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function down(): void
    {
        // Keep permission definitions: user/group assignments may already use them.
        $db = Database::connect();
        foreach (self::ROUTES as [$method, $permission]) {
            $db->query(
                'DELETE rrp FROM route_registry_permissions rrp
                 INNER JOIN route_registry rr ON rr.id = rrp.route_id
                 WHERE rr.module = ?
                   AND rr.controller = ?
                   AND rr.method = ?
                   AND rrp.permission = ?',
                ['Accounting', 'AccountingApiController', $method, $permission]
            );
        }
    }
}
