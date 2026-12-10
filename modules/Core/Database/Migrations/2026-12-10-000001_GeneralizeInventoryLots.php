<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Generalize product_batches as an internal inventory-lot record.
 *
 * The legacy table name and batch_id foreign keys remain intact for backward
 * compatibility. lot_code is the internal identity; batch_number is optional
 * external supplier/manufacturer metadata.
 */
final class GeneralizeInventoryLots extends Migration
{
    private const TABLE = 'product_batches';
    private const LOT_INDEX = 'uq_product_batches_tenant_unit_lot_code';
    private const SOURCE_INDEX = 'idx_product_batches_source';

    public function up(): void
    {
        $apps = Database::connect('apps');
        $this->assertTableExists($apps);

        $this->addColumnIfMissing(
            $apps,
            'lot_code',
            "VARCHAR(40) NULL AFTER id"
        );
        $this->addColumnIfMissing(
            $apps,
            'source_type',
            "VARCHAR(30) NOT NULL DEFAULT 'goods_receipt' AFTER goods_receipt_item_id"
        );
        $this->addColumnIfMissing(
            $apps,
            'source_id',
            'BIGINT UNSIGNED NULL AFTER source_type'
        );
        $this->addColumnIfMissing(
            $apps,
            'source_line_id',
            'BIGINT UNSIGNED NULL AFTER source_id'
        );

        // Preserve existing references while assigning deterministic internal
        // lot codes to all historical rows.
        $apps->query(
            "UPDATE " . self::TABLE . "
             SET lot_code = CONCAT('LOT-', LPAD(id, 12, '0'))
             WHERE lot_code IS NULL OR TRIM(lot_code) = ''"
        );

        // Backfill generic provenance from the existing Goods Receipt relation.
        $apps->query(
            "UPDATE product_batches pb
             LEFT JOIN goods_receipt_items gri
               ON gri.id = pb.goods_receipt_item_id
             LEFT JOIN goods_receipts gr
               ON gr.id = gri.goods_receipt_id
             SET pb.source_type = 'goods_receipt',
                 pb.source_id = COALESCE(pb.source_id, gr.id),
                 pb.source_line_id = COALESCE(pb.source_line_id, pb.goods_receipt_item_id)"
        );

        $apps->query(
            'ALTER TABLE ' . self::TABLE
            . ' MODIFY COLUMN lot_code VARCHAR(40) NOT NULL'
        );

        $this->makeColumnNullable(
            $apps,
            'batch_number',
            'VARCHAR(80)'
        );
        $this->makeColumnNullable(
            $apps,
            'goods_receipt_item_id',
            'BIGINT UNSIGNED'
        );

        if (! $this->indexExists($apps, self::LOT_INDEX)) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE
                . ' ADD UNIQUE INDEX ' . self::LOT_INDEX
                . ' (organization_id, organization_unit_id, lot_code)'
            );
        }

        if (! $this->indexExists($apps, self::SOURCE_INDEX)) {
            $apps->query(
                'ALTER TABLE ' . self::TABLE
                . ' ADD INDEX ' . self::SOURCE_INDEX
                . ' (organization_id, organization_unit_id, source_type, source_id, source_line_id)'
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
            throw new RuntimeException(
                'Inventory lot migration: product_batches table is missing.'
            );
        }
    }

    private function addColumnIfMissing(
        BaseConnection $apps,
        string $column,
        string $definition
    ): void {
        if ($this->columnExists($apps, $column)) {
            return;
        }

        $apps->query(
            'ALTER TABLE ' . self::TABLE
            . ' ADD COLUMN ' . $column . ' ' . $definition
        );
    }

    private function columnExists(
        BaseConnection $apps,
        string $column
    ): bool {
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

    private function makeColumnNullable(
        BaseConnection $apps,
        string $columnName,
        string $expectedType
    ): void {
        $column = $apps->query(
            'SELECT COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [self::TABLE, $columnName]
        )->getRowArray();

        if ($column === null) {
            throw new RuntimeException(
                'Inventory lot migration: product_batches.' . $columnName . ' is missing.'
            );
        }

        if ($column['IS_NULLABLE'] === 'YES') {
            return;
        }

        $actualType = strtoupper(trim((string) $column['COLUMN_TYPE']));
        if ($actualType !== $expectedType) {
            throw new RuntimeException(
                'Inventory lot migration: unsupported ' . $columnName
                . ' column type (' . $actualType . '); manual migration required.'
            );
        }

        $charset = $column['CHARACTER_SET_NAME']
            ? ' CHARACTER SET ' . preg_replace(
                '/[^a-zA-Z0-9_]/',
                '',
                (string) $column['CHARACTER_SET_NAME']
            )
            : '';
        $collation = $column['COLLATION_NAME']
            ? ' COLLATE ' . preg_replace(
                '/[^a-zA-Z0-9_]/',
                '',
                (string) $column['COLLATION_NAME']
            )
            : '';

        $apps->query(
            'ALTER TABLE ' . self::TABLE
            . ' MODIFY COLUMN ' . $columnName . ' '
            . $expectedType . $charset . $collation . ' NULL'
        );
    }

    private function indexExists(
        BaseConnection $apps,
        string $index
    ): bool {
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
        // Deliberately retain internal lot identity and provenance. Removing
        // them could break historical movement traceability after rollback.
    }
}
