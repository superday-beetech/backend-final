<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Aligns inventory ledger schema with generic tracking:
 * - NULL batch_id means no lot identity.
 * - generated batch_key keeps nullable identities unique.
 * - valuation layers and per-product tracking policy are guaranteed to exist.
 *
 * Existing rows are preserved. Legacy batch_id=0 sentinels are normalized to
 * NULL only after the column has been made nullable.
 */
final class GeneralizeInventoryLedger extends Migration
{
    private const BALANCE_INDEX = 'uq_inventory_balance_identity';
    private const TRANSFER_INDEX = 'uq_inventory_transfer_product_identity';
    private const OPNAME_INDEX = 'uq_stock_opname_product_identity';

    public function up(): void
    {
        $apps = Database::connect('apps');

        $this->ensureInventoryLayers($apps);
        $this->ensureProductInventorySettings($apps);

        foreach ([
            'inventory_balances',
            'inventory_layers',
            'inventory_transfer_items',
            'stock_movements',
            'stock_opname_items',
            'delivery_items',
            'purchase_return_items',
            'sales_return_items',
            'sale_items',
        ] as $table) {
            $this->ensureNullableBatchId($apps, $table);
        }

        if ($this->tableExists($apps, 'inventory_balances')) {
            $this->ensureGeneratedBatchKey($apps, 'inventory_balances');
            $this->ensureUniqueIdentityIndex(
                $apps,
                'inventory_balances',
                'uq_inventory_balance',
                self::BALANCE_INDEX,
                'organization_id, organization_unit_id, location_id, product_id, batch_key'
            );
        }

        if ($this->tableExists($apps, 'inventory_transfer_items')) {
            $this->ensureGeneratedBatchKey($apps, 'inventory_transfer_items');
            $this->ensureUniqueIdentityIndex(
                $apps,
                'inventory_transfer_items',
                'uq_inventory_transfer_batch',
                self::TRANSFER_INDEX,
                'transfer_id, product_id, batch_key'
            );
        }

        if ($this->tableExists($apps, 'stock_opname_items')) {
            $this->ensureGeneratedBatchKey($apps, 'stock_opname_items');
            $this->ensureUniqueIdentityIndex(
                $apps,
                'stock_opname_items',
                'stock_opname_id_batch_id',
                self::OPNAME_INDEX,
                'stock_opname_id, product_id, batch_key'
            );
        }

        $this->backfillMissingInventoryLayers($apps);
    }

    private function ensureInventoryLayers(BaseConnection $apps): void
    {
        $apps->query("
            CREATE TABLE IF NOT EXISTS inventory_layers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NULL DEFAULT NULL,
                quantity_on_hand DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                unit_cost DECIMAL(18,6) NOT NULL,
                received_at DATETIME NOT NULL,
                expired_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_inventory_layers_issue (
                    organization_id, organization_unit_id, location_id,
                    product_id, batch_id, received_at, id
                ),
                KEY idx_inventory_layers_expiry (
                    organization_id, organization_unit_id, location_id,
                    product_id, expired_at, received_at, id
                ),
                KEY fk_inventory_layers_location_tenant (
                    location_id, organization_id, organization_unit_id
                ),
                KEY fk_inventory_layers_batch_tenant (
                    batch_id, product_id, organization_id, organization_unit_id
                ),
                CONSTRAINT fk_inventory_layers_batch_tenant
                    FOREIGN KEY (batch_id, product_id, organization_id, organization_unit_id)
                    REFERENCES product_batches (id, product_id, organization_id, organization_unit_id)
                    ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT fk_inventory_layers_location_tenant
                    FOREIGN KEY (location_id, organization_id, organization_unit_id)
                    REFERENCES inventory_locations (id, organization_id, organization_unit_id)
                    ON DELETE RESTRICT ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function ensureProductInventorySettings(BaseConnection $apps): void
    {
        $apps->query("
            CREATE TABLE IF NOT EXISTS product_inventory_settings (
                product_id BIGINT UNSIGNED NOT NULL,
                tracking_method ENUM('none','lot','serial') NOT NULL DEFAULT 'lot',
                requires_expiry TINYINT(1) NOT NULL DEFAULT 0,
                allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0,
                costing_method ENUM('fifo','weighted_average') NOT NULL DEFAULT 'fifo',
                issue_strategy ENUM('fifo','fefo','manual') NULL DEFAULT NULL,
                stock_managed TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (product_id),
                CONSTRAINT fk_product_inventory_settings_product
                    FOREIGN KEY (product_id) REFERENCES products (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!$this->columnExists($apps, 'product_inventory_settings', 'issue_strategy')) {
            $apps->query(
                "ALTER TABLE product_inventory_settings
                 ADD COLUMN issue_strategy ENUM('fifo','fefo','manual') NULL DEFAULT NULL
                 AFTER costing_method"
            );
        }
    }

    private function backfillMissingInventoryLayers(BaseConnection $apps): void
    {
        if (
            !$this->tableExists($apps, 'inventory_balances')
            || !$this->tableExists($apps, 'inventory_layers')
        ) {
            return;
        }

        $inconsistent = $apps->query("
            SELECT COUNT(*) AS total
            FROM inventory_balances ib
            LEFT JOIN (
                SELECT organization_id, organization_unit_id, location_id,
                       product_id, batch_id, SUM(quantity_on_hand) AS layer_quantity
                FROM inventory_layers
                GROUP BY organization_id, organization_unit_id, location_id, product_id, batch_id
            ) il
              ON il.organization_id = ib.organization_id
             AND il.organization_unit_id = ib.organization_unit_id
             AND il.location_id = ib.location_id
             AND il.product_id = ib.product_id
             AND il.batch_id <=> ib.batch_id
            WHERE COALESCE(il.layer_quantity, 0) > ib.quantity_on_hand + 0.0005
        ")->getRowArray();

        if ((int) ($inconsistent['total'] ?? 0) > 0) {
            throw new RuntimeException(
                'Inventory migration dihentikan: total valuation layer melebihi saldo inventory pada satu atau lebih identitas.'
            );
        }

        $expiryGap = $apps->query("
            SELECT COUNT(*) AS total
            FROM inventory_balances ib
            INNER JOIN product_inventory_settings pis
                ON pis.product_id = ib.product_id
               AND pis.requires_expiry = 1
            LEFT JOIN product_batches pb ON pb.id = ib.batch_id
            LEFT JOIN (
                SELECT organization_id, organization_unit_id, location_id,
                       product_id, batch_id, SUM(quantity_on_hand) AS layer_quantity
                FROM inventory_layers
                GROUP BY organization_id, organization_unit_id, location_id, product_id, batch_id
            ) il
              ON il.organization_id = ib.organization_id
             AND il.organization_unit_id = ib.organization_unit_id
             AND il.location_id = ib.location_id
             AND il.product_id = ib.product_id
             AND il.batch_id <=> ib.batch_id
            WHERE ib.quantity_on_hand - COALESCE(il.layer_quantity, 0) > 0.0005
              AND (ib.batch_id IS NULL OR pb.expired_at IS NULL)
        ")->getRowArray();

        if ((int) ($expiryGap['total'] ?? 0) > 0) {
            throw new RuntimeException(
                'Inventory migration dihentikan: tanggal kedaluwarsa wajib tidak tersedia untuk backfill layer.'
            );
        }

        $apps->query("
            INSERT INTO inventory_layers (
                organization_id, organization_unit_id, location_id,
                product_id, batch_id, quantity_on_hand, unit_cost,
                received_at, expired_at, created_at, updated_at
            )
            SELECT
                ib.organization_id,
                ib.organization_unit_id,
                ib.location_id,
                ib.product_id,
                ib.batch_id,
                ROUND(ib.quantity_on_hand - COALESCE(il.layer_quantity, 0), 3),
                ib.unit_cost,
                COALESCE(ib.created_at, NOW()),
                pb.expired_at,
                NOW(),
                NOW()
            FROM inventory_balances ib
            LEFT JOIN (
                SELECT organization_id, organization_unit_id, location_id,
                       product_id, batch_id, SUM(quantity_on_hand) AS layer_quantity
                FROM inventory_layers
                GROUP BY organization_id, organization_unit_id, location_id, product_id, batch_id
            ) il
              ON il.organization_id = ib.organization_id
             AND il.organization_unit_id = ib.organization_unit_id
             AND il.location_id = ib.location_id
             AND il.product_id = ib.product_id
             AND il.batch_id <=> ib.batch_id
            LEFT JOIN product_batches pb ON pb.id = ib.batch_id
            WHERE ib.quantity_on_hand - COALESCE(il.layer_quantity, 0) > 0.0005
        ");
    }

    private function ensureNullableBatchId(BaseConnection $apps, string $table): void
    {
        if (!$this->tableExists($apps, $table) || !$this->columnExists($apps, $table, 'batch_id')) {
            return;
        }

        $column = $apps->query(
            'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, 'batch_id']
        )->getRowArray();

        if ($column === null) {
            return;
        }

        $columnType = strtolower(trim((string) $column['COLUMN_TYPE']));
        if ($columnType !== 'bigint unsigned') {
            throw new RuntimeException(
                'Inventory ledger migration: unsupported ' . $table . '.batch_id type (' . $columnType . ').'
            );
        }

        if ($column['IS_NULLABLE'] !== 'YES' || $column['COLUMN_DEFAULT'] !== null) {
            $apps->query(
                'ALTER TABLE ' . $table
                . ' MODIFY COLUMN batch_id BIGINT UNSIGNED NULL DEFAULT NULL'
            );
        }

        // Legacy no-lot rows used 0. Normalize after NULL becomes legal.
        $apps->query('UPDATE ' . $table . ' SET batch_id = NULL WHERE batch_id = 0');
    }

    private function ensureGeneratedBatchKey(BaseConnection $apps, string $table): void
    {
        if (!$this->columnExists($apps, $table, 'batch_key')) {
            $apps->query(
                'ALTER TABLE ' . $table
                . ' ADD COLUMN batch_key BIGINT UNSIGNED'
                . ' GENERATED ALWAYS AS (COALESCE(batch_id, 0)) STORED'
            );
        }
    }

    private function ensureUniqueIdentityIndex(
        BaseConnection $apps,
        string $table,
        string $legacyIndex,
        string $canonicalIndex,
        string $columns
    ): void {
        if (!$this->indexExists($apps, $table, $canonicalIndex)) {
            $apps->query(
                'ALTER TABLE ' . $table
                . ' ADD UNIQUE INDEX ' . $canonicalIndex
                . ' (' . $columns . ')'
            );
        }

        if ($legacyIndex !== $canonicalIndex && $this->indexExists($apps, $table, $legacyIndex)) {
            $apps->query(
                'ALTER TABLE ' . $table . ' DROP INDEX ' . $legacyIndex
            );
        }
    }

    private function tableExists(BaseConnection $apps, string $table): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) === 1;
    }

    private function columnExists(BaseConnection $apps, string $table, string $column): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists(BaseConnection $apps, string $table, string $index): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    public function down(): void
    {
        // Intentionally non-destructive. Converting nullable identities back
        // to batch_id=0 would merge distinct product balances and can corrupt
        // operational history.
    }
}
