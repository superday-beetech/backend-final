<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Permission untuk pengaturan tenant organisasi.
 * Tidak memberikan grant otomatis ke group; assignment mengikuti kebijakan RBAC.
 */
final class AddOrganizationSettingsPermissions extends Migration
{
    private const PERMISSIONS = [
        ['core.organization-settings.view', 'Melihat pengaturan organisasi dan unit.'],
        ['core.organization-settings.update', 'Mengubah pengaturan organisasi dan unit.'],
    ];

    public function up(): void
    {
        $db = Database::connect('default');
        $now = date('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as [$name, $description]) {
            $existing = $db->table('auth_permissions')
                ->select('id')
                ->where('name', $name)
                ->get()
                ->getRowArray();

            if ($existing !== null) {
                $db->table('auth_permissions')
                    ->where('id', (int) $existing['id'])
                    ->update([
                        'description' => $description,
                        'updated_at' => $now,
                    ]);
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
    }

    public function down(): void
    {
        // Preserve permission records and any assignments created after migration.
    }
}
