<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddPurchaseOrderWorkflowPermissions extends Migration
{
    private const PERMISSIONS = [
        ['procurement.purchase-api.review', 'Memproses tahap review Purchase Order.'],
        ['procurement.purchase-api.final-approve', 'Memproses persetujuan akhir Purchase Order.'],
        ['procurement.workflow.manage', 'Mengelola konfigurasi workflow Purchase Order per unit.'],
    ];

    public function up(): void
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as [$name, $description]) {
            $exists = $db->table('auth_permissions')
                ->select('id')
                ->where('name', $name)
                ->get()
                ->getRowArray();

            if ($exists) {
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
        // Permission names are retained to protect role/user assignments.
    }
}
