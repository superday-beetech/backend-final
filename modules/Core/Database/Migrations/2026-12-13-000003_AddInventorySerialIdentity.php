<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Adds explicit serial identity to the generic inventory lot record.
 * A serial is unique per product within an organization; NULL remains valid
 * for ordinary lot and untracked products.
 */
final class AddInventorySerialIdentity extends Migration
{
    private const TABLE = 'product_batches';
    private const COLUMN = 'serial_number';
    private const INDEX = 'uq_product_batches_tenant_product_serial';

    public function up(): void
    {
        $apps = Database::connect('apps');

        $table = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        )->getRowArray();

        if ((int) ($table['total'] ?? 0) !== 1) {
            throw new RuntimeException('Serial identity migration: product_batches table is missing.');
        }

        if (!$this->columnExists($apps)) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE
                . ' ADD COLUMN ' . self::COLUMN
                . ' VARCHAR(100) NULL AFTER batch_number'
            );
        }

        if (!$this->indexExists($apps)) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE
                . ' ADD UNIQUE INDEX ' . self::INDEX
                . ' (organization_id, product_id, serial_number)'
            );
        }
    }

    private function columnExists(BaseConnection $apps): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [self::TABLE, self::COLUMN]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists(BaseConnection $apps): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?',
            [self::TABLE, self::INDEX]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    public function down(): void
    {
        // Retain serial identity data to protect inventory traceability.
    }
}
