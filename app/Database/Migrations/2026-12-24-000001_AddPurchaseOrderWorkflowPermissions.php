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
                $routeId = (int) $route['id'];
                $db->table('route_registry')
                    ->where('id', $routeId)
                    ->update($routeData);
            } else {
                $maxRouteId = $db->table('route_registry')
                    ->selectMax('id', 'max_id')
                    ->get()
                    ->getRowArray();
                $routeId = (int) ($maxRouteId['max_id'] ?? 0) + 1;
                $routeData['id'] = $routeId;
                $routeData['created_at'] = $now;
                $db->table('route_registry')->insert($routeData);
            }

            $httpVerb = $method === 'workflowConfigView' ? 'GET' : 'POST';
            $verbExists = $db->table('route_registry_verbs')
                ->where('route_id', $routeId)
                ->where('http_verb', $httpVerb)
                ->countAllResults() > 0;
            if (!$verbExists) {
                $maxVerbId = $db->table('route_registry_verbs')
                    ->selectMax('id', 'max_id')
                    ->get()
                    ->getRowArray();
                $db->table('route_registry_verbs')->insert([
                    'id' => (int) ($maxVerbId['max_id'] ?? 0) + 1,
                    'route_id' => $routeId,
                    'http_verb' => $httpVerb,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Permission names are retained to protect role/user assignments.
    }
}
