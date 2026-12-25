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

            if ($db->transStatus() === false) {
                throw new RuntimeException('Gagal mendaftarkan HTTP POST untuk Route Registry apply.');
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
