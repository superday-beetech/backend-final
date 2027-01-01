<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

final class SeedOrganizationRbacNavigation extends Migration
{
    private const MENU = [
        'title' => 'Role & Permission Organisasi',
        'slug' => 'organization-rbac',
        'url' => '/core/organization/roles',
        'icon' => 'shield-check',
        'component_key' => 'core/organization/views/OrganizationRolesView',
    ];

    public function up(): void
    {
        $db = Database::connect('default');
        foreach (['menus', 'menu_groups', 'auth_groups'] as $table) {
            if (! $db->tableExists($table)) {
                throw new RuntimeException("Tabel {$table} tidak ditemukan.");
            }
        }
        if (! $db->fieldExists('component_key', 'menus')) {
            throw new RuntimeException('Kolom menus.component_key belum tersedia.');
        }

        $groups = array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            $db->table('auth_groups')->select('name')->get()->getResultArray()
        )));
        if ($groups === []) {
            throw new RuntimeException('Tidak ada auth_groups untuk menetapkan visibilitas menu RBAC organisasi.');
        }

        if (! $db->transBegin()) {
            throw new RuntimeException('Gagal memulai migrasi navigasi RBAC organisasi.');
        }

        try {
            $existing = $db->table('menus')
                ->select('id')
                ->where('position', 'sidebar')
                ->where('section', 'frontend')
                ->where('slug', self::MENU['slug'])
                ->limit(1)->get()->getRowArray();

            $now = date('Y-m-d H:i:s');
            $data = [
                'title' => self::MENU['title'],
                'slug' => self::MENU['slug'],
                'url' => self::MENU['url'],
                'icon' => self::MENU['icon'],
                'component_key' => self::MENU['component_key'],
                'parent_id' => null,
                'position' => 'sidebar',
                'section' => 'frontend',
                'is_active' => 1,
                'updated_at' => $now,
            ];

            if ($existing) {
                $menuId = (int) $existing['id'];
                $db->table('menus')->where('id', $menuId)->update($data);
            } else {
                $sequenceRow = $db->table('menus')
                    ->selectMax('sequence', 'max_sequence')
                    ->where('position', 'sidebar')
                    ->where('section', 'frontend')
                    ->get()->getRowArray();
                $data['sequence'] = (int) ($sequenceRow['max_sequence'] ?? 0) + 1;
                $data['created_at'] = $now;
                $db->table('menus')->insert($data);
                $menuId = (int) $db->insertID();
            }

            foreach ($groups as $groupName) {
                $exists = $db->table('menu_groups')
                    ->where('menu_id', $menuId)
                    ->where('group_name', $groupName)
                    ->countAllResults();
                if ($exists === 0) {
                    $db->table('menu_groups')->insert([
                        'menu_id' => $menuId,
                        'group_name' => $groupName,
                    ]);
                }
            }

            if ($db->transStatus() === false || ! $db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan navigasi RBAC organisasi.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function down(): void
    {
        // Keep administrator-customizable navigation and group assignments.
    }
}
