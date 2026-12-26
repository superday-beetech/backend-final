<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

final class SeedSalesNavigationMenus extends Migration
{
    private const POSITION = 'sidebar';
    private const SECTION = 'frontend';

    private const MENUS = [
        ['key' => 'dashboard', 'title' => 'Dashboard', 'url' => '/sales/dashboard', 'slug' => 'sales-dashboard', 'icon' => 'layout-dashboard', 'component_key' => 'sales/SalesDashboardView', 'parent' => 'sales'],
        ['key' => 'orders', 'title' => 'Sales Orders', 'url' => '#', 'slug' => 'sales-orders', 'icon' => 'shopping-cart', 'component_key' => null, 'parent' => 'sales'],
        ['key' => 'orders-list', 'title' => 'Daftar Pesanan', 'url' => '/sales/orders', 'slug' => 'sales-orders-list', 'icon' => 'list', 'component_key' => 'sales/SalesOrdersView', 'parent' => 'orders'],
        ['key' => 'orders-create', 'title' => 'Buat Pesanan', 'url' => '/sales/orders/new', 'slug' => 'sales-orders-create', 'icon' => 'plus-circle', 'component_key' => 'sales/SalesOrderCreateView', 'parent' => 'orders'],
        ['key' => 'orders-approvals', 'title' => 'Persetujuan Pesanan', 'url' => '/sales/orders/approvals', 'slug' => 'sales-orders-approvals', 'icon' => 'clipboard-check', 'component_key' => 'sales/SalesOrdersView', 'parent' => 'orders'],
        ['key' => 'orders-history', 'title' => 'Riwayat Pesanan', 'url' => '/sales/orders/history', 'slug' => 'sales-orders-history', 'icon' => 'history', 'component_key' => 'sales/SalesOrdersView', 'parent' => 'orders'],
        ['key' => 'fulfillment', 'title' => 'Fulfillment', 'url' => '#', 'slug' => 'sales-fulfillment', 'icon' => 'package-check', 'component_key' => null, 'parent' => 'sales'],
        ['key' => 'fulfillment-list', 'title' => 'Daftar Pemenuhan', 'url' => '/sales/fulfillment', 'slug' => 'sales-fulfillment-list', 'icon' => 'package', 'component_key' => 'sales/SalesFulfillmentView', 'parent' => 'fulfillment'],
        ['key' => 'delivery-history', 'title' => 'Riwayat Pengiriman', 'url' => '/sales/fulfillment/deliveries', 'slug' => 'sales-delivery-history', 'icon' => 'truck', 'component_key' => 'sales/SalesShipmentView', 'parent' => 'fulfillment'],
        ['key' => 'invoices', 'title' => 'Sales Invoices', 'url' => '/sales/invoices', 'slug' => 'sales-invoices', 'icon' => 'file-text', 'component_key' => 'sales/SalesInvoicesView', 'parent' => 'sales'],
        ['key' => 'payments', 'title' => 'Customer Payments', 'url' => '/sales/customer-payments', 'slug' => 'sales-customer-payments', 'icon' => 'wallet', 'component_key' => 'finance/CustomerPaymentView', 'parent' => 'sales'],
        ['key' => 'pos', 'title' => 'POS', 'url' => '/sales/pos', 'slug' => 'sales-pos', 'icon' => 'monitor', 'component_key' => 'sales/PosView', 'parent' => 'sales'],
    ];

    public function up(): void
    {
        $db = Database::connect('default');

        if (! $db->tableExists('menus')) {
            throw new RuntimeException('Tabel menus tidak ditemukan pada database cakra.');
        }

        if (! $db->fieldExists('component_key', 'menus')) {
            $this->forge->addColumn('menus', [
                'component_key' => [
                    'type' => 'VARCHAR',
                    'constraint' => 160,
                    'null' => true,
                    'after' => 'url',
                ],
            ]);
        }

        foreach (['menu_groups', 'auth_groups'] as $table) {
            if (! $db->tableExists($table)) {
                throw new RuntimeException("Tabel {$table} tidak ditemukan pada database cakra.");
            }
        }

        $groups = array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            $db->table('auth_groups')->select('name')->get()->getResultArray()
        )));
        if ($groups === []) {
            throw new RuntimeException('Tidak ada auth_groups untuk mengatur visibilitas menu Sales.');
        }

        $db->transBegin();
        try {
            $ids = [
                'sales' => $this->upsertMenu($db, [
                    'title' => 'Sales',
                    'slug' => 'sales',
                    'url' => '#',
                    'icon' => 'chart-no-axes-combined',
                    'component_key' => null,
                ], 0, null),
            ];

            foreach (self::MENUS as $index => $menu) {
                $parentKey = $menu['parent'];
                $parentId = (int) ($ids[$parentKey] ?? 0);
                if ($parentId < 1) {
                    throw new RuntimeException("Parent menu Sales '{$parentKey}' belum tersedia.");
                }
                $ids[$menu['key']] = $this->upsertMenu($db, $menu, $parentId, $index + 1);
            }

            foreach ($ids as $menuId) {
                $assigned = $db->table('menu_groups')
                    ->select('menu_id')
                    ->where('menu_id', $menuId)
                    ->limit(1)
                    ->get()
                    ->getRowArray();
                if ($assigned) {
                    continue;
                }
                foreach ($groups as $groupName) {
                    $db->table('menu_groups')->insert([
                        'menu_id' => $menuId,
                        'group_name' => $groupName,
                    ]);
                }
            }

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Gagal menyimpan struktur menu Sales.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    private function upsertMenu($db, array $menu, int $parentId, ?int $sequence): int
    {
        $existing = $db->table('menus')
            ->select('id')
            ->where('position', self::POSITION)
            ->where('section', self::SECTION)
            ->where('slug', $menu['slug'])
            ->limit(1)
            ->get()
            ->getRowArray();

        $now = date('Y-m-d H:i:s');
        $data = [
            'title' => $menu['title'],
            'slug' => $menu['slug'],
            'url' => $menu['url'],
            'icon' => $menu['icon'],
            'component_key' => $menu['component_key'],
            'parent_id' => $parentId > 0 ? $parentId : null,
            'position' => self::POSITION,
            'section' => self::SECTION,
            'is_active' => 1,
            'updated_at' => $now,
        ];

        if ($existing) {
            $db->table('menus')->where('id', (int) $existing['id'])->update($data);
            return (int) $existing['id'];
        }

        if ($sequence === null) {
            $row = $db->table('menus')
                ->selectMax('sequence', 'max_sequence')
                ->where('position', self::POSITION)
                ->where('section', self::SECTION)
                ->get()
                ->getRowArray();
            $sequence = (int) ($row['max_sequence'] ?? 0) + 1;
        }
        $data['sequence'] = $sequence;
        $data['created_at'] = $now;
        $db->table('menus')->insert($data);
        return (int) $db->insertID();
    }

    public function down(): void
    {
        // Keep menu data and component mappings: administrators may customize
        // menu hierarchy and group assignments after the migration is applied.
    }
}
