<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Menambahkan permission eksplisit untuk administrasi keanggotaan group user.
 *
 * Permission dipersistenkan tanpa otomatis memberikannya ke group mana pun.
 * Penetapan grant tetap menjadi keputusan administrator melalui RBAC.
 */
final class AddUserGroupManagementPermissions extends Migration
{
    private const PERMISSIONS = [
        [
            'rbac.user-groups.view',
            'Melihat daftar pengguna dan keanggotaan group.',
        ],
        [
            'rbac.user-groups.update',
            'Mengubah group yang dimiliki pengguna.',
        ],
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
        // Permission dipertahankan agar grant yang sudah dibuat tidak rusak.
    }
}
