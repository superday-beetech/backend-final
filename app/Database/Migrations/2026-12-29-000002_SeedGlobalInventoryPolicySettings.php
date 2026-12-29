<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Adds platform-wide baseline values and editor metadata for inventory policy.
 * Tenant overrides remain in cakra_apps.tbl_settings.
 */
final class SeedGlobalInventoryPolicySettings extends Migration
{
    private const TABLE = 'settings';

    public function up(): void
    {
        if (!$this->db->tableExists(self::TABLE)) {
            throw new RuntimeException('Tabel settings tidak ditemukan.');
        }

        $definitions = [
            [
                'key' => 'tracking_method',
                'type' => 'string',
                'value' => 'lot',
                'input' => 'select',
                'label' => 'Metode tracking default',
                'description' => 'Metode pelacakan default persediaan untuk organisasi/unit yang tidak memiliki override.',
                'options' => [
                    ['label' => 'Tanpa pelacakan', 'value' => 'none'],
                    ['label' => 'Lot / Batch', 'value' => 'lot'],
                    ['label' => 'Nomor serial', 'value' => 'serial'],
                ],
            ],
            [
                'key' => 'issue_strategy',
                'type' => 'string',
                'value' => 'fifo',
                'input' => 'select',
                'label' => 'Strategi pengeluaran default',
                'description' => 'Urutan pemilihan stok. FEFO mengutamakan tanggal kedaluwarsa.',
                'options' => [
                    ['label' => 'FIFO', 'value' => 'fifo'],
                    ['label' => 'FEFO', 'value' => 'fefo'],
                    ['label' => 'Manual', 'value' => 'manual'],
                ],
            ],
            [
                'key' => 'costing_method',
                'type' => 'string',
                'value' => 'fifo',
                'input' => 'select',
                'label' => 'Metode costing default',
                'description' => 'Metode penilaian biaya persediaan.',
                'options' => [
                    ['label' => 'FIFO', 'value' => 'fifo'],
                    ['label' => 'Rata-rata tertimbang', 'value' => 'weighted_average'],
                ],
            ],
            [
                'key' => 'requires_expiry',
                'type' => 'boolean',
                'value' => '0',
                'input' => 'switch',
                'label' => 'Wajib tanggal kedaluwarsa',
                'description' => 'Default kewajiban mencatat tanggal kedaluwarsa.',
                'options' => null,
            ],
            [
                'key' => 'allow_negative_stock',
                'type' => 'boolean',
                'value' => '0',
                'input' => 'switch',
                'label' => 'Izinkan stok negatif',
                'description' => 'Default izin transaksi dengan saldo persediaan negatif.',
                'options' => null,
            ],
            [
                'key' => 'stock_managed',
                'type' => 'boolean',
                'value' => '1',
                'input' => 'switch',
                'label' => 'Kelola kuantitas stok',
                'description' => 'Default pengelolaan saldo persediaan produk.',
                'options' => null,
            ],
        ];

        foreach ($definitions as $definition) {
            $existing = $this->db->table(self::TABLE)
                ->where('class', 'Inventory')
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
                'class' => 'Inventory',
                'key' => $definition['key'],
                'value' => $definition['value'],
                'context' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep platform values and metadata: they may have been edited by an administrator.
    }
}
