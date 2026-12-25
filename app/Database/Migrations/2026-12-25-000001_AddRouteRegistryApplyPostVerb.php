<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

final class AddRouteRegistryApplyPostVerb extends Migration
{
    private const MIGRATION_TIMESTAMP = '2026-12-25 00:00:00';

    public function up(): void
    {
        $db = Database::connect('default');
        $db->transBegin();

        try {
            $route = $db->query(
                "SELECT id, is_discovered, is_routable, is_allowed
                 FROM route_registry
                 WHERE module = ? AND endpoint = ?
                 LIMIT 1
                 FOR UPDATE",
                ['RouteRegistry', 'RouteRegistryApiController::apply']
            )->getRowArray();

            if ($route === null) {
                throw new RuntimeException('RouteRegistryApiController::apply belum terdaftar.');
            }

            if (
                (int) $route['is_discovered'] !== 1
                || (int) $route['is_routable'] !== 1
                || (int) $route['is_allowed'] !== 1
            ) {
                throw new RuntimeException('Endpoint apply belum aktif pada Route Registry. Migrasi tidak akan mengubah kebijakan aksesnya.');
            }

            $routeId = (int) $route['id'];

            // apply mutates the registry; GET must never be an accepted verb.
            $db->table('route_registry_verbs')
                ->where('route_id', $routeId)
                ->where('http_verb', 'GET')
                ->delete();

            $exists = $db->table('route_registry_verbs')
                ->where('route_id', $routeId)
                ->where('http_verb', 'POST')
                ->countAllResults() > 0;

            if (! $exists) {
                $max = $db->table('route_registry_verbs')
                    ->selectMax('id', 'max_id')
                    ->get()
                    ->getRowArray();

                $nextId = (int) ($max['max_id'] ?? 0) + 1;
                $db->table('route_registry_verbs')->insert([
                    'id' => $nextId,
                    'route_id' => $routeId,
                    'http_verb' => 'POST',
                    'created_at' => self::MIGRATION_TIMESTAMP,
                    'updated_at' => self::MIGRATION_TIMESTAMP,
                ]);
            }

            $permissionMap = [
                ['registered', 'routeregistry.registered'],
                ['scan', 'routeregistry.scan'],
                ['apply', 'routeregistry.apply'],
                ['getVerbs', 'routeregistry.getverbs'],
                ['saveVerbs', 'routeregistry.getverbs'],
                ['updateStatus', 'routeregistry.update'],
            ];

            foreach ($permissionMap as [$method, $permission]) {
                $apiRoute = $db->table('route_registry')
                    ->select('id')
                    ->where('module', 'RouteRegistry')
                    ->where('endpoint', 'RouteRegistryApiController::' . $method)
                    ->where('is_discovered', 1)
                    ->where('is_routable', 1)
                    ->where('is_allowed', 1)
                    ->get()
                    ->getRowArray();

                if ($apiRoute === null) {
                    throw new RuntimeException('Endpoint RouteRegistryApiController::' . $method . ' belum aktif.');
                }

                $permissionExists = $db->table('auth_permissions')
                    ->where('name', $permission)
                    ->countAllResults() > 0;
                if (! $permissionExists) {
                    throw new RuntimeException('Permission ' . $permission . ' belum tersedia.');
                }

                $mappingExists = $db->table('route_registry_permissions')
                    ->where('route_id', (int) $apiRoute['id'])
                    ->where('permission', $permission)
                    ->countAllResults() > 0;

                if (! $mappingExists) {
                    $maxPermission = $db->table('route_registry_permissions')
                        ->selectMax('id', 'max_id')
                        ->get()
                        ->getRowArray();

                    $db->table('route_registry_permissions')->insert([
                        'id' => (int) ($maxPermission['max_id'] ?? 0) + 1,
                        'route_id' => (int) $apiRoute['id'],
                        'permission' => $permission,
                        'created_at' => self::MIGRATION_TIMESTAMP,
                        'updated_at' => self::MIGRATION_TIMESTAMP,
                    ]);
                }
            }

            if ($db->transStatus() === false) {
                throw new RuntimeException('Gagal mendaftarkan izin API Route Registry.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function down(): void
    {
        // Hanya hapus baris yang dibuat oleh migrasi ini; pertahankan konfigurasi
        // POST yang mungkin sudah ada sebelum migrasi dijalankan.
        $db = Database::connect('default');
        $route = $db->table('route_registry')
            ->select('id')
            ->where('module', 'RouteRegistry')
            ->where('endpoint', 'RouteRegistryApiController::apply')
            ->get()
            ->getRowArray();

        if ($route === null) {
            return;
        }

        $routeId = (int) $route['id'];
        $apiPermissions = [
            'routeregistry.registered',
            'routeregistry.scan',
            'routeregistry.apply',
            'routeregistry.getverbs',
            'routeregistry.update',
        ];
        $apiEndpoints = [
            'RouteRegistryApiController::registered',
            'RouteRegistryApiController::scan',
            'RouteRegistryApiController::apply',
            'RouteRegistryApiController::getVerbs',
            'RouteRegistryApiController::saveVerbs',
            'RouteRegistryApiController::updateStatus',
        ];
        foreach ($apiEndpoints as $endpoint) {
            $apiRoute = $db->table('route_registry')
                ->select('id')
                ->where('module', 'RouteRegistry')
                ->where('endpoint', $endpoint)
                ->get()
                ->getRowArray();
            if ($apiRoute === null) {
                continue;
            }
            $db->table('route_registry_permissions')
                ->where('route_id', (int) $apiRoute['id'])
                ->whereIn('permission', $apiPermissions)
                ->where('created_at', self::MIGRATION_TIMESTAMP)
                ->delete();
        }

        $db->table('route_registry_verbs')
            ->where('route_id', $routeId)
            ->where('http_verb', 'POST')
            ->where('created_at', self::MIGRATION_TIMESTAMP)
            ->delete();

        $getExists = $db->table('route_registry_verbs')
            ->where('route_id', $routeId)
            ->where('http_verb', 'GET')
            ->countAllResults() > 0;
        if (! $getExists) {
            $max = $db->table('route_registry_verbs')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();
            $db->table('route_registry_verbs')->insert([
                'id' => (int) ($max['max_id'] ?? 0) + 1,
                'route_id' => $routeId,
                'http_verb' => 'GET',
                'created_at' => self::MIGRATION_TIMESTAMP,
                'updated_at' => self::MIGRATION_TIMESTAMP,
            ]);
        }
    }
}
