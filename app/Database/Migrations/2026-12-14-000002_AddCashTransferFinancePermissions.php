<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddCashTransferFinancePermissions extends Migration
{
    private const PERMISSIONS = [
        ['finance.cash_transfers.view', 'Melihat transfer kas dan bank.'],
        ['finance.cash_transfers.create', 'Mencatat transfer kas dan bank.'],
    ];

    private const ROUTES = [
        ['cashTransfers', 'finance.cash_transfers.view'],
        ['createCashTransfers', 'finance.cash_transfers.create'],
        ['cashTransfersExportCsv', 'finance.reports.export'],
        ['cashTransfersExportExcel', 'finance.reports.export'],
        ['cashTransfersExportPdf', 'finance.reports.export'],
    ];

    public function up(): void
    {
        $db = Database::connect();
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
    }

    public function down(): void
    {
        $db = Database::connect();
        foreach (self::ROUTES as [$method, $permission]) {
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
        // Keep permission definitions so existing assignments are not orphaned.
    }
}
