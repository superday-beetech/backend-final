<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

final class MoveDistributionNavigationToSalesAndLogistics extends Migration
{
    private const POSITION = 'sidebar';
    private const SECTION = 'frontend';

    public function up(): void
    {
        $db = Database::connect('default');
        foreach (['menus', 'menu_groups', 'auth_groups'] as $table) {
            if (! $db->tableExists($table)) {
                throw new RuntimeException("Tabel {$table} tidak ditemukan.");
            }
        }

        if (! $db->fieldExists('component_key', 'menus')) {
            throw new RuntimeException('Kolom menus.component_key belum tersedia. Jalankan migrasi navigasi Sales terlebih dahulu.');
        }

        $sales = $db->table('menus')->select('id')
            ->where('position', self::POSITION)
            ->where('section', self::SECTION)
            ->where('slug', 'sales')
            ->limit(1)->get()->getRowArray();

        if (! $sales) {
            throw new RuntimeException('Menu induk Sales tidak ditemukan.');
        }

        $groups = array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            $db->table('auth_groups')->select('name')->get()->getResultArray()
        )));
        if ($groups === []) {
            throw new RuntimeException('Tidak ada grup autentikasi untuk mengatur menu distribusi dan logistik.');
        }

        if (! $db->transBegin()) {
            throw new RuntimeException('Gagal memulai migrasi menu distribusi dan logistik.');
        }

        try {
            $logisticsId = $this->upsertMenu($db, [
                'title' => 'Logistics',
                'slug' => 'logistics',
                'url' => '#',
                'icon' => 'truck',
                'component_key' => null,
            ], null);

            $distributionId = $this->upsertMenu($db, [
                'title' => 'Distribution',
                'slug' => 'sales-distribution',
                'url' => '#',
                'icon' => 'boxes',
                'component_key' => null,
            ], (int) $sales['id']);

            $deliveryId = $this->upsertMenu($db, [
                'title' => 'Pengiriman Distribusi',
                'slug' => 'logistics-deliveries',
                'url' => '/logistic/distribution-deliveries',
                'icon' => 'truck',
                'component_key' => 'logistic/distribution/views/DeliveryView',
            ], $logisticsId);

            $ordersId = $this->upsertMenu($db, [
                'title' => 'Pesanan Distribusi',
                'slug' => 'sales-distribution-orders',
                'url' => '/sales/distribution/orders',
                'icon' => 'clipboard-list',
                'component_key' => 'sales/distribution/views/DistributionOrderView',
            ], $distributionId);

            $salesDeliveriesId = $this->upsertMenu($db, [
                'title' => 'Pengiriman Sales',
                'slug' => 'logistics-sales-deliveries',
                'url' => '/logistic/sales-deliveries',
                'icon' => 'truck',
                'component_key' => 'logistic/views/SalesShipmentView',
            ], $logisticsId);

            // Matikan tautan lama dari Pharmacy dan Sales Fulfillment.
            // Dokumen transaksi tetap disimpan pada tabel aslinya.
            $db->table('menus')
                ->like('url', '/pharmacy/distribution', 'after')
                ->update(['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
            $db->table('menus')
                ->where('position', self::POSITION)
                ->where('section', self::SECTION)
                ->where('slug', 'sales-delivery-history')
                ->update(['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);

            foreach ([$logisticsId, $distributionId, $deliveryId, $ordersId, $salesDeliveriesId] as $menuId) {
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
            }

            if ($db->transStatus() === false || ! $db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan menu distribusi dan logistik.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    private function upsertMenu($db, array $menu, ?int $parentId): int
    {
        $existing = $db->table('menus')->select('id')
            ->where('position', self::POSITION)
            ->where('section', self::SECTION)
            ->where('slug', $menu['slug'])
            ->limit(1)->get()->getRowArray();

        $now = date('Y-m-d H:i:s');
        $data = [
            'title' => $menu['title'],
            'slug' => $menu['slug'],
            'url' => $menu['url'],
            'icon' => $menu['icon'],
            'component_key' => $menu['component_key'],
            'parent_id' => $parentId,
            'position' => self::POSITION,
            'section' => self::SECTION,
            'is_active' => 1,
            'updated_at' => $now,
        ];

        if ($existing) {
            $id = (int) $existing['id'];
            $db->table('menus')->where('id', $id)->update($data);
            return $id;
        }

        $sequence = (int) ($db->table('menus')
            ->selectMax('sequence', 'max_sequence')
            ->where('position', self::POSITION)
            ->where('section', self::SECTION)
            ->get()->getRowArray()['max_sequence'] ?? 0) + 1;

        $data['sequence'] = $sequence;
        $data['created_at'] = $now;
        $db->table('menus')->insert($data);
        return (int) $db->insertID();
    }

    public function down(): void
    {
        // Menu dipertahankan agar perubahan navigasi yang sudah disesuaikan admin tidak hilang.
    }
}
