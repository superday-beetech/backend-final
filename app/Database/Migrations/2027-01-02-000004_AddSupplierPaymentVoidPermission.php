<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentVoidPermission extends Migration
{
    public function up(): void
    {
        $db = Database::connect();
        $permissions = [
            ['finance.supplier_payments.void', 'Membatalkan pembayaran supplier dengan jurnal pembalik.', 'voidSupplierPayments'],
            ['finance.receivables.aging.view', 'Melihat aging piutang pelanggan.', 'receivablesAging'],
            ['finance.payables.aging.view', 'Melihat aging hutang supplier.', 'payablesAging'],
        ];

        $db->transBegin();
        try {
            foreach ($permissions as [$permission, $description, $method]) {
                $existing = $db->table('auth_permissions')
                    ->select('id')
                    ->where('name', $permission)
                    ->get()
                    ->getRowArray();

                if ($existing) {
                    $db->table('auth_permissions')
                        ->where('id', (int) $existing['id'])
                        ->update(['description' => $description, 'updated_at' => date('Y-m-d H:i:s')]);
                } else {
                    $max = $db->table('auth_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
                    $db->table('auth_permissions')->insert([
                        'id' => (int) ($max['max_id'] ?? 0) + 1,
                        'name' => $permission,
                        'description' => $description,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }

                $routes = $db->table('route_registry')
                    ->select('id')
                    ->where('module', 'Finance')
                    ->where('controller', 'FinanceApiController')
                    ->where('method', $method)
                    ->get()
                    ->getResultArray();

                foreach ($routes as $route) {
                    $routeId = (int) $route['id'];
                    $exists = $db->table('route_registry_permissions')
                        ->where('route_id', $routeId)
                        ->where('permission', $permission)
                        ->countAllResults() > 0;
                    if (!$exists) {
                        $max = $db->table('route_registry_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
                        $db->table('route_registry_permissions')->insert([
                            'id' => (int) ($max['max_id'] ?? 0) + 1,
                            'route_id' => $routeId,
                            'permission' => $permission,
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyimpan permission Finance.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function down(): void
    {
        $db = Database::connect();
        $routes = [
            ['voidSupplierPayments', 'finance.supplier_payments.void'],
            ['receivablesAging', 'finance.receivables.aging.view'],
            ['payablesAging', 'finance.payables.aging.view'],
        ];
        foreach ($routes as [$method, $permission]) {
            $db->query(
                'DELETE rrp FROM route_registry_permissions rrp
                 INNER JOIN route_registry rr ON rr.id = rrp.route_id
                 WHERE rr.module = ?
                   AND rr.controller = ?
                   AND rr.method = ?
                   AND rrp.permission = ?',
                ['Finance', 'FinanceApiController', $method, $permission]
            );
        }
    }
}
