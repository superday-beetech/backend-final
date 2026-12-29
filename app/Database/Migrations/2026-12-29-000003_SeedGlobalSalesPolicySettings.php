<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Seeds platform defaults and field metadata for editable Sales policies.
 * Organization and unit overrides remain in cakra_apps.tbl_settings.
 */
final class SeedGlobalSalesPolicySettings extends Migration
{
    private const TABLE = 'settings';

    public function up(): void
    {
        if (!$this->db->tableExists(self::TABLE)) {
            throw new RuntimeException('Tabel settings tidak ditemukan.');
        }

        $definitions = [
            [
                'key' => 'max_item_discount_percent',
                'type' => 'float',
                'value' => '100',
                'input' => 'number',
                'label' => 'Batas diskon per item (%)',
                'description' => 'Batas diskon maksimum yang dapat diterapkan pada satu item.',
                'options' => null,
            ],
            [
                'key' => 'max_header_discount_percent',
                'type' => 'float',
                'value' => '100',
                'input' => 'number',
                'label' => 'Batas diskon transaksi (%)',
                'description' => 'Batas diskon maksimum pada total transaksi.',
                'options' => null,
            ],
            [
                'key' => 'tax_mode',
                'type' => 'string',
                'value' => 'client',
                'input' => 'select',
                'label' => 'Mode perhitungan pajak',
                'description' => 'Client mempertahankan perilaku lama; Server menghitung pajak dari subtotal setelah diskon.',
                'options' => [
                    ['label' => 'Dari payload transaksi (legacy)', 'value' => 'client'],
                    ['label' => 'Hitung oleh server', 'value' => 'server'],
                ],
            ],
            [
                'key' => 'tax_rate_percent',
                'type' => 'float',
                'value' => '0',
                'input' => 'number',
                'label' => 'Tarif pajak default (%)',
                'description' => 'Tarif pajak ketika mode perhitungan server digunakan.',
                'options' => null,
            ],
            [
                'key' => 'sale_date_max_age_hours',
                'type' => 'integer',
                'value' => '24',
                'input' => 'number',
                'label' => 'Batas umur tanggal penjualan (jam)',
                'description' => 'Batas tanggal transaksi ke belakang untuk mendukung sinkronisasi offline.',
                'options' => null,
            ],
        ];

        foreach ($definitions as $definition) {
            $existing = $this->db->table(self::TABLE)
                ->where('class', 'Sales')
                ->where('key', $definition['key'])
                ->where('context', null)
                ->get()
                ->getRowArray();

            $metadata = [
                'type' => $definition['type'],
                'field_input' => $definition['input'],
                'field_label' => $definition['label'],
                'field_options' => $definition['options'] === null
                    ? null
                    : json_encode($definition['options'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'field_rows' => null,
                'field_placeholder' => null,
                'field_multiple' => 0,
                'field_description' => $definition['description'],
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($existing !== null) {
                $this->db->table(self::TABLE)
                    ->where('id', (int) $existing['id'])
                    ->update($metadata);
                continue;
            }

            $maxId = $this->db->table(self::TABLE)
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

            $now = date('Y-m-d H:i:s');
            $this->db->table(self::TABLE)->insert($metadata + [
                'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                'class' => 'Sales',
                'key' => $definition['key'],
                'value' => $definition['value'],
                'context' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep administrator-managed global policy values and metadata on rollback.
    }
}
