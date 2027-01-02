<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

final class SeedSalesDeliveryRouteAccess extends Migration
{
    private const PERMISSIONS = [
        'sales.delivery.view' => 'Melihat Sales Delivery dan riwayat pengirimannya.',
        'sales.delivery.create' => 'Membuat dokumen Sales Delivery.',
        'sales.delivery.dispatch' => 'Memberangkatkan Sales Delivery.',
        'sales.delivery.receive' => 'Mengonfirmasi penerimaan dan Proof of Delivery.',
        'sales.delivery.cancel' => 'Membatalkan Sales Delivery draft.',
    ];

    private const ENDPOINTS = [
        ['method' => 'index', 'verb' => 'GET', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api', 'permission' => 'sales.delivery.view'],
        ['method' => 'show', 'verb' => 'GET', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api/*', 'permission' => 'sales.delivery.view'],
        ['method' => 'createAction', 'verb' => 'POST', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api/create/*', 'permission' => 'sales.delivery.create'],
        ['method' => 'shipAction', 'verb' => 'POST', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api/ship/*', 'permission' => 'sales.delivery.dispatch'],
        ['method' => 'deliverAction', 'verb' => 'POST', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api/deliver/*', 'permission' => 'sales.delivery.receive'],
        ['method' => 'cancelAction', 'verb' => 'POST', 'route' => 'api/v1/logistic/sales-fulfillment-delivery-api/cancel/*', 'permission' => 'sales.delivery.cancel'],
        ['module' => 'Sales', 'controller' => 'SalesFulfillmentApiController', 'namespace' => 'Modules\\Sales\\Controllers\\API\\V1\\SalesFulfillmentApiController', 'method' => 'index', 'verb' => 'GET', 'route' => 'api/v1/sales/sales-fulfillment-api', 'permission' => 'sales.delivery.view'],
    ];

    public function up(): void
    {
        $db = Database::connect('default');
        foreach (['route_registry', 'route_registry_verbs', 'route_registry_permissions', 'auth_permissions', 'auth_groups', 'auth_groups_permissions'] as $table) {
            if (!$db->tableExists($table)) {
                throw new RuntimeException("Tabel {$table} tidak ditemukan untuk registrasi Sales Delivery.");
            }
        }

        $now = date('Y-m-d H:i:s');
        $db->transBegin();
        try {
            $permissionIds = [];
            foreach (self::PERMISSIONS as $name => $description) {
                $permission = $db->table('auth_permissions')->select('id')->where('name', $name)->get()->getRowArray();
                if (!$permission) {
                    $max = $db->table('auth_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
                    $db->table('auth_permissions')->insert([
                        'id' => (int) ($max['max_id'] ?? 0) + 1,
                        'name' => $name,
                        'description' => $description,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $permissionIds[$name] = (int) $db->insertID();
                    if ($permissionIds[$name] < 1) {
                        $permissionIds[$name] = (int) ($max['max_id'] ?? 0) + 1;
                    }
                } else {
                    $permissionIds[$name] = (int) $permission['id'];
                }
            }

            // Grant operational permissions to admin/developer groups. Ordinary
            // users receive access only when an administrator explicitly assigns it.
            $groups = $db->table('auth_groups')->select('id')->whereIn('name', ['admin', 'developer'])->get()->getResultArray();
            foreach ($groups as $group) {
                foreach ($permissionIds as $permissionId) {
                    $exists = $db->table('auth_groups_permissions')
                        ->where('group_id', (int) $group['id'])
                        ->where('permission_id', $permissionId)
                        ->countAllResults();
                    if ($exists === 0) {
                        $db->table('auth_groups_permissions')->insert([
                            'group_id' => (int) $group['id'],
                            'permission_id' => $permissionId,
                            'created_at' => $now,
                        ]);
                    }
                }
            }

            foreach (self::ENDPOINTS as $item) {
                $module = $item['module'] ?? 'Logistic';
                $controller = $item['controller'] ?? 'SalesFulfillmentDeliveryApiController';
                $namespace = $item['namespace'] ?? 'Modules\\Logistic\\Controllers\\API\\V1\\SalesFulfillmentDeliveryApiController';
                $endpoint = $controller . '::' . $item['method'];
                $route = $db->table('route_registry')->select('id')
                    ->where('module', $module)->where('endpoint', $endpoint)->get()->getRowArray();
                $data = [
                    'module' => $module,
                    'controller' => $controller,
                    'method' => $item['method'],
                    'endpoint' => $endpoint,
                    'url_route' => $item['route'],
                    'namespace' => 'Modules\Logistic\Controllers\API\V1\SalesFulfillmentDeliveryApiController',
                    'is_discovered' => 1,
                    'is_routable' => 1,
                    'is_allowed' => 1,
                    'scan_status' => 'synced',
                    'last_scanned_at' => $now,
                    'updated_at' => $now,
                ];

                if ($route) {
                    $routeId = (int) $route['id'];
                    $db->table('route_registry')->where('id', $routeId)->update($data);
                } else {
                    $max = $db->table('route_registry')->selectMax('id', 'max_id')->get()->getRowArray();
                    $routeId = (int) ($max['max_id'] ?? 0) + 1;
                    $data['id'] = $routeId;
                    $data['created_at'] = $now;
                    $db->table('route_registry')->insert($data);
                }

                $verbExists = $db->table('route_registry_verbs')
                    ->where('route_id', $routeId)->where('http_verb', $item['verb'])->countAllResults();
                if ($verbExists === 0) {
                    $max = $db->table('route_registry_verbs')->selectMax('id', 'max_id')->get()->getRowArray();
                    $db->table('route_registry_verbs')->insert([
                        'id' => (int) ($max['max_id'] ?? 0) + 1,
                        'route_id' => $routeId,
                        'http_verb' => $item['verb'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $mappingExists = $db->table('route_registry_permissions')
                    ->where('route_id', $routeId)->where('permission', $item['permission'])->countAllResults();
                if ($mappingExists === 0) {
                    $max = $db->table('route_registry_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
                    $db->table('route_registry_permissions')->insert([
                        'id' => (int) ($max['max_id'] ?? 0) + 1,
                        'route_id' => $routeId,
                        'permission' => $item['permission'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            if ($db->transStatus() === false || !$db->transCommit()) {
                throw new RuntimeException('Gagal mendaftarkan akses Sales Delivery.');
            }
            service('routeRegistryAccess')->clearCache();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function down(): void
    {
        // Retain route and permission records to preserve any role/user assignments.
    }
}
