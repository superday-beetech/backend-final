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
        $permission = 'finance.supplier_payments.void';
        $description = 'Membatalkan pembayaran supplier dengan jurnal pembalik.';

        $existing = $db->table('auth_permissions')
            ->select('id')
            ->where('name', $permission)
            ->get()
            ->getRowArray();

        if (!$existing) {
            $max = $db->table('auth_permissions')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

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
            ->where('method', 'voidSupplierPayments')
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

    public function down(): void
    {
        $db = Database::connect();
        $db->query(
            'DELETE rrp FROM route_registry_permissions rrp
             INNER JOIN route_registry rr ON rr.id = rrp.route_id
             WHERE rr.module = ?
               AND rr.controller = ?
               AND rr.method = ?
               AND rrp.permission = ?',
            ['Finance', 'FinanceApiController', 'voidSupplierPayments', 'finance.supplier_payments.void']
        );
    }
}
