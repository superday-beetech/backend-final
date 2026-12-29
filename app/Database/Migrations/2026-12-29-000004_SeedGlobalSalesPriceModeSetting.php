<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/** Adds the platform baseline for the Sales price-validation mode. */
final class SeedGlobalSalesPriceModeSetting extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('settings')) {
            throw new RuntimeException('Tabel settings tidak ditemukan.');
        }

        $existing = $this->db->table('settings')
            ->where('class', 'Sales')
            ->where('key', 'price_mode')
            ->where('context', null)
            ->get()
            ->getRowArray();

        $metadata = [
            'type' => 'string',
            'field_input' => 'select',
            'field_label' => 'Mode validasi harga',
            'field_options' => json_encode([
                ['label' => 'Nonaktif', 'value' => 'off'],
                ['label' => 'Peringatan', 'value' => 'warn'],
                ['label' => 'Wajib sesuai harga referensi', 'value' => 'enforce'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'field_rows' => null,
            'field_placeholder' => null,
            'field_multiple' => 0,
            'field_description' => 'Menentukan apakah perbedaan harga jual dengan harga referensi diabaikan, diperingatkan, atau wajib dipatuhi.',
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($existing !== null) {
            $this->db->table('settings')
                ->where('id', (int) $existing['id'])
                ->update($metadata);
            return;
        }

        $maxId = $this->db->table('settings')
            ->selectMax('id', 'max_id')
            ->get()
            ->getRowArray();

        $this->db->table('settings')->insert($metadata + [
            'id' => (int) ($maxId['max_id'] ?? 0) + 1,
            'class' => 'Sales',
            'key' => 'price_mode',
            'value' => 'enforce',
            'context' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function down(): void
    {
        // Preserve admin-managed settings during rollback.
    }
}
