<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use Modules\RouteRegistry\Services\RouteRegistryService;

final class AddCashierShiftPermissions extends Migration
{
    private const PERMISSIONS = [
        ['sales.cashier_shifts.view', 'Melihat status dan laporan shift kasir.'],
        ['sales.cashier_shifts.open', 'Membuka shift kasir.'],
        ['sales.cashier_shifts.close', 'Menutup dan merekonsiliasi shift kasir.'],
    ];

    private const VERBS = [
        ['cashierShift', ['GET']],
        ['openCashierShift', ['POST']],
        ['closeCashierShift', ['POST']],
        ['cashierShiftReport', ['GET']],
    ];

    private const ROUTES = [
        ['cashierShift', 'sales.cashier_shifts.view'],
        ['cashierShiftReport', 'sales.cashier_shifts.view'],
        ['openCashierShift', 'sales.cashier_shifts.open'],
        ['closeCashierShift', 'sales.cashier_shifts.close'],
    ];

    public function up(): void
    {
        $db = Database::connect();
        foreach (self::PERMISSIONS as [$name, $description]) {
            $existing = $db->table('auth_permissions')->select('id')->where('name', $name)->get()->getRowArray();
            if ($existing) continue;
            $max = $db->table('auth_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
            $db->table('auth_permissions')->insert([
                'id' => (int) ($max['max_id'] ?? 0) + 1,
                'name' => $name,
                'description' => $description,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Pastikan endpoint baru terdaftar sebelum mengaitkan permission.
        // Hanya endpoint Cashier Shift milik SalesApiController yang diaktifkan.
        $registry = new RouteRegistryService();
        $permissionByMethod = [];
        foreach (self::VERBS as [$method, $verbs]) {
            $registry->saveVerbs('SalesApiController::' . $method, $verbs);
        }

        foreach (self::ROUTES as [$method, $permission]) {
            $permissionByMethod[$method] = $permission;
        }
        $scan = $registry->scanPreview();
        $selected = [];
        foreach (($scan['items'] ?? []) as $item) {
            if (
                ($item['module'] ?? null) === 'Sales'
                && ($item['controller'] ?? null) === 'SalesApiController'
                && isset($permissionByMethod[$item['method'] ?? ''])
            ) {
                $item['permission'] = $permissionByMethod[$item['method']];
                $selected[] = $item;
            }
        }
        if ($selected !== []) {
            $registry->apply('insert', $selected);
        }

        foreach (self::ROUTES as [$method, $permission]) {
            $routes = $db->table('route_registry')->select('id')
                ->where('module', 'Sales')
                ->where('controller', 'SalesApiController')
                ->where('method', $method)->get()->getResultArray();
            foreach ($routes as $route) {
                $exists = $db->table('route_registry_permissions')
                    ->where('route_id', (int) $route['id'])
                    ->where('permission', $permission)->countAllResults() > 0;
                if ($exists) continue;
                $max = $db->table('route_registry_permissions')->selectMax('id', 'max_id')->get()->getRowArray();
                $db->table('route_registry_permissions')->insert([
                    'id' => (int) ($max['max_id'] ?? 0) + 1,
                    'route_id' => (int) $route['id'],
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
                 WHERE rr.module = ? AND rr.controller = ? AND rr.method = ? AND rrp.permission = ?',
                ['Sales', 'SalesApiController', $method, $permission]
            );
        }
        // Permission rows are intentionally retained to avoid breaking group assignments.
    }
}
