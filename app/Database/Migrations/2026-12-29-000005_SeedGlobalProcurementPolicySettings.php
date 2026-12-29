<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/** Seeds global defaults for editable Procurement discount policies. */
final class SeedGlobalProcurementPolicySettings extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('settings')) {
            throw new RuntimeException('Tabel settings tidak ditemukan.');
        }

        $definitions = [
            [
                'key' => 'max_item_discount_percent',
                'value' => '100',
                'label' => 'Batas diskon per item PO (%)',
                'description' => 'Batas diskon maksimum pada nilai satu item Purchase Order.',
            ],
            [
                'key' => 'max_header_discount_percent',
                'value' => '100',
                'label' => 'Batas diskon total PO (%)',
                'description' => 'Batas diskon maksimum pada subtotal Purchase Order setelah diskon item.',
            ],
        ];

        foreach ($definitions as $definition) {
            $existing = $this->db->table('settings')
                ->where('class', 'Procurement')
                ->where('key', $definition['key'])
                ->where('context', null)
                ->get()
                ->getRowArray();

            $metadata = [
                'type' => 'float',
                'field_input' => 'number',
                'field_label' => $definition['label'],
                'field_options' => null,
                'field_rows' => null,
                'field_placeholder' => null,
                'field_multiple' => 0,
                'field_description' => $definition['description'],
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($existing !== null) {
                $this->db->table('settings')
                    ->where('id', (int) $existing['id'])
                    ->update($metadata);
                continue;
            }

            $maxId = $this->db->table('settings')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

            $this->db->table('settings')->insert($metadata + [
                'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                'class' => 'Procurement',
                'key' => $definition['key'],
                'value' => $definition['value'],
                'context' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        // Preserve business-managed settings on rollback.
    }
}
