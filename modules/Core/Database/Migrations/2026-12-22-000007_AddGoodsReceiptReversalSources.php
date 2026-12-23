<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddGoodsReceiptReversalSources extends Migration
{
    private function addMissingColumns($db, string $table, array $definitions): void
    {
        $rows = $db->query('SHOW COLUMNS FROM ' . $table)->getResultArray();
        $existing = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Field'], $rows), true);
        foreach ($definitions as $column => $definition) {
            if (!isset($existing[$column])) {
                $db->query('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
            }
        }
    }

    public function up(): void
    {
        $apps = Database::connect('apps');
        $this->addMissingColumns($apps, 'inventory_layers', [
            'source_type' => 'VARCHAR(40) NULL AFTER expired_at',
            'source_id' => 'BIGINT UNSIGNED NULL AFTER source_type',
            'source_quantity' => 'DECIMAL(18,3) NULL AFTER source_id',
        ]);
        $indexes = $apps->query('SHOW INDEX FROM inventory_layers')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (!isset($names['idx_inventory_layer_source'])) {
            $apps->query('ALTER TABLE inventory_layers
                ADD KEY idx_inventory_layer_source (organization_id, organization_unit_id, source_type, source_id)');
        }

        $this->addMissingColumns($apps, 'goods_receipts', [
            'void_reason' => 'VARCHAR(500) NULL AFTER status',
            'voided_by' => 'BIGINT UNSIGNED NULL AFTER void_reason',
            'voided_at' => 'DATETIME NULL AFTER voided_by',
        ]);
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $indexes = $apps->query('SHOW INDEX FROM inventory_layers')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (isset($names['idx_inventory_layer_source'])) {
            $apps->query('ALTER TABLE inventory_layers DROP INDEX idx_inventory_layer_source');
        }
        foreach (['source_quantity', 'source_id', 'source_type'] as $column) {
            if ($apps->fieldExists($column, 'inventory_layers')) $apps->query('ALTER TABLE inventory_layers DROP COLUMN ' . $column);
        }
        foreach (['voided_at', 'voided_by', 'void_reason'] as $column) {
            if ($apps->fieldExists($column, 'goods_receipts')) $apps->query('ALTER TABLE goods_receipts DROP COLUMN ' . $column);
        }
    }
}
