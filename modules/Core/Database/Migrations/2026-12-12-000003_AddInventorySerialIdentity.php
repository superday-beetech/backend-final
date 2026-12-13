<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Stores one internal inventory lot row per serialized unit.
 * Serial identity remains attached to product_batches so existing stock,
 * movement, sale and transfer ledgers retain their batch_id relationship.
 */
final class AddInventorySerialIdentity extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        if (!$this->tableExists($apps, 'product_batches')) {
            return;
        }

        if (!$this->columnExists($apps, 'product_batches', 'serial_number')) {
            $apps->query(
                'ALTER TABLE product_batches
                 ADD COLUMN serial_number VARCHAR(120) NULL AFTER batch_number'
            );
        }

        if (!$this->indexExists($apps, 'product_batches', 'uq_product_batches_tenant_serial')) {
            $apps->query(
                'ALTER TABLE product_batches
                 ADD UNIQUE INDEX uq_product_batches_tenant_serial
                 (organization_id, organization_unit_id, serial_number)'
            );
        }
    }

    public function down(): void
    {
        // Preserve serial identity and transaction references on rollback.
    }

    private function tableExists($db, string $table): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) === 1;
    }

    private function columnExists($db, string $table, string $column): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists($db, string $table, string $index): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }
}
