<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Sales Deliveries is the Sales workspace over Logistics-owned delivery records.
 * Logistics retains execution and distribution delivery navigation.
 */
final class PlaceSalesDeliveriesUnderSales extends Migration
{
    public function up(): void
    {
        $db = Database::connect('default');
        $sales = $db->table('menus')->select('id')
            ->where('position', 'sidebar')->where('section', 'frontend')
            ->where('slug', 'sales')->limit(1)->get()->getRowArray();
        $delivery = $db->table('menus')->select('id')
            ->where('position', 'sidebar')->where('section', 'frontend')
            ->where('slug', 'logistics-sales-deliveries')->limit(1)->get()->getRowArray();

        if (!$sales || !$delivery) {
            throw new RuntimeException('Menu Sales atau Sales Deliveries belum tersedia. Jalankan migrasi navigasi Logistics terlebih dahulu.');
        }

        $db->table('menus')->where('id', (int) $delivery['id'])->update([
            'title' => 'Sales Deliveries',
            'slug' => 'sales-deliveries',
            'url' => '/sales/deliveries',
            'parent_id' => (int) $sales['id'],
            'component_key' => 'logistic/views/SalesShipmentView',
            'is_active' => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        // The original Sales navigation migration created a second, stale
        // history entry pointing to a removed Sales view. Keep one workspace.
        $legacyHistory = $db->table('menus')->select('id')
            ->where('position', 'sidebar')->where('section', 'frontend')
            ->where('slug', 'sales-delivery-history')->limit(1)->get()->getRowArray();
        if ($legacyHistory) {
            $db->table('menus')->where('id', (int) $legacyHistory['id'])->update([
                'is_active' => 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        // Preserve admin-customized menu state; rollback is intentionally non-destructive.
    }
}
