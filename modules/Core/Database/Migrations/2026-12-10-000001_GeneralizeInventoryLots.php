<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Introduce a stable internal identity for every inventory lot.
 *
 * product_batches remains the physical inventory-layer table for backward
 * compatibility. batch_number is retained as optional external metadata.
 */
final class GeneralizeInventoryLots extends Migration
{
    private const TABLE = 'product_batches';
    private const LOT_INDEX = 'uq_product_batches_tenant_lot_code';

    public function up(): void
    {
        $apps = Database::connect('apps');
        $this->assertTableExists($apps);

        if (! $this->columnExists($apps, 'lot_code')) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE . ' ADD COLUMN lot_code VARCHAR(40) NULL AFTER id'
            );
        }

        // Preserve all existing rows and assign deterministic internal IDs.
        $apps->query(
            "UPDATE " . self::TABLE . "
             SET lot_code = CONCAT('LOT-', LPAD(id, 12, '0'))
             WHERE lot_code IS NULL OR TRIM(lot_code) = ''"
        );

        $apps->query(
            'ALTER TABLE ' . self::TABLE . ' MODIFY COLUMN lot_code VARCHAR(40) NOT NULL'
        );

        // External supplier/manufacturer lot references are not mandatory
        // for generic stock (e.g. untracked retail goods or internal production).
        $this->makeExternalBatchNumberNullable($apps);

        if (! $this->indexExists($apps, self::LOT_INDEX)) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE
                . ' ADD UNIQUE INDEX ' . self::LOT_INDEX
                . ' (organization_id, organization_unit_id, lot_code)'
            );
        }
    }

    private function assertTableExists(BaseConnection $apps): void
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) !== 1) {
            throw new RuntimeException('Inventory lot migration: product_batches table is missing.');
        }
    }

    private function columnExists(BaseConnection $apps, string $column): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [self::TABLE, $column]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function makeExternalBatchNumberNullable(BaseConnection $apps): void
    {
        $column = $apps->query(
            'SELECT COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [self::TABLE, 'batch_number']
        )->getRowArray();

        if ($column === null) {
            throw new RuntimeException('Inventory lot migration: product_batches.batch_number is missing.');
        }

        if ($column['IS_NULLABLE'] === 'YES') {
            return;
        }

        $type = strtoupper(trim((string) $column['COLUMN_TYPE']));
        if (! preg_match('/^(?:VAR)?CHAR\([0-9]+\)$/', $type)) {
            throw new RuntimeException(
                'Inventory lot migration: unsupported batch_number column type; manual migration required.'
            );
        }

        $charset = $column['CHARACTER_SET_NAME']
            ? ' CHARACTER SET ' . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column['CHARACTER_SET_NAME'])
            : '';
        $collation = $column['COLLATION_NAME']
            ? ' COLLATE ' . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column['COLLATION_NAME'])
            : '';

        $apps->query(
            'ALTER TABLE ' . self::TABLE . ' MODIFY COLUMN batch_number '
            . $type . $charset . $collation . ' NULL'
        );
    }

    private function indexExists(BaseConnection $apps, string $index): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?',
            [self::TABLE, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    public function down(): void
    {
        // Keep lot identities and the unique constraint to avoid invalidating
        // stock movements or historical references on rollback.
    }
}
