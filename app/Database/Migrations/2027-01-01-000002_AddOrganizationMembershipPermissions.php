<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Permission untuk administrasi membership organisasi dan penugasan unit.
 * Tidak memberikan grant otomatis kepada group mana pun.
 */
final class AddOrganizationMembershipPermissions extends Migration
{
    private const PERMISSIONS = [
        ['core.organization-memberships.view', 'Melihat keanggotaan pengguna dalam organisasi.'],
        ['core.organization-memberships.create', 'Menambahkan pengguna ke organisasi.'],
        ['core.organization-memberships.update', 'Mengubah status dan penugasan unit membership.'],
        ['core.organization-memberships.delete', 'Menonaktifkan keanggotaan pengguna dalam organisasi.'],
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
        // Jangan hapus permission yang mungkin sudah memiliki assignment.
    }
}
