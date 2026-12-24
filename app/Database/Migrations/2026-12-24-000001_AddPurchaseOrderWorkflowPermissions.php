<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddPurchaseOrderWorkflowPermissions extends Migration
{
    private const PERMISSIONS = [
        ['procurement.purchase-api.review', 'Memproses tahap review Purchase Order.'],
        ['procurement.purchase-api.final-approve', 'Memproses persetujuan akhir Purchase Order.'],
        ['procurement.workflow.manage', 'Mengelola konfigurasi workflow Purchase Order per unit.'],
    ];

    public function up(): void
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as [$name, $description]) {
            $exists = $db->table('auth_permissions')
                ->select('id')
                ->where('name', $name)
                ->get()
                ->getRowArray();

            if ($exists) {
                continue;
            }

            $maxId = $db->table('auth_permissions')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

            $db->table('auth_permissions')->insert([
                'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                'name' => $name,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // These two settings endpoints must be routable immediately after deployment.
        // Their actual authorization is the explicit procurement.workflow.manage override.
        foreach (['workflowConfigView', 'workflowConfigAction'] as $method) {
            $endpoint = 'PurchaseApiController::' . $method;
            $route = $db->table('route_registry')
                ->select('id')
                ->where('module', 'Procurement')
                ->where('endpoint', $endpoint)
                ->get()
                ->getRowArray();

            $routeData = [
                'module' => 'Procurement',
                'controller' => 'PurchaseApiController',
                'method' => $method,
                'endpoint' => $endpoint,
                'url_route' => 'api/v1/procurement/purchase-api/workflowConfig',
                'namespace' => 'Modules\\\\Procurement\\\\Controllers\\\\API\\\\V1\\\\PurchaseApiController',
                'is_discovered' => 1,
                'is_routable' => 1,
                'is_allowed' => 1,
                'scan_status' => 'synced',
                'last_scanned_at' => $now,
                'updated_at' => $now,
            ];

            if ($route) {
                $db->table('route_registry')
                    ->where('id', (int) $route['id'])
                    ->update($routeData);
                continue;
            }

            $maxRouteId = $db->table('route_registry')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();
            $routeData['id'] = (int) ($maxRouteId['max_id'] ?? 0) + 1;
            $routeData['created_at'] = $now;
            $db->table('route_registry')->insert($routeData);
        }
    }

    public function down(): void
    {
        // Permission names are retained to protect role/user assignments.
    }
}
