<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Establishes location-aware inventory schema without discarding operational data.
 *
 * product_batches.quantity_remaining remains the compatibility aggregate for a
 * batch across all locations. inventory_balances is the location-level ledger
 * used for allocation and must sum to the batch aggregate.
 */
final class InventoryMultiLocationFoundation extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        foreach (['inventory_locations', 'inventory_balances', 'product_batches',
            'stock_movements', 'sales', 'goods_receipts', 'stock_opnames'] as $table) {
            $this->assertTableExists($apps, $table);
        }

        $this->assertSingleActiveDefaultLocations($apps);
        $this->ensureColumn($apps, 'stock_movements', 'location_id',
            'BIGINT UNSIGNED NULL AFTER organization_unit_id');
        $this->ensureColumn($apps, 'sales', 'location_id',
            'BIGINT UNSIGNED NULL AFTER organization_unit_id');
        $this->ensureColumn($apps, 'goods_receipts', 'location_id',
            'BIGINT UNSIGNED NULL AFTER organization_unit_id');
        $this->ensureColumn($apps, 'stock_opnames', 'location_id',
            'BIGINT UNSIGNED NULL AFTER organization_unit_id');

        foreach (['stock_movements', 'sales', 'goods_receipts', 'stock_opnames'] as $table) {
            $apps->query(
                'UPDATE ' . $table . ' t
                 INNER JOIN inventory_locations l
                    ON l.organization_id = t.organization_id
                   AND l.organization_unit_id = t.organization_unit_id
                   AND l.is_default = 1
                   AND l.is_active = 1
                 SET t.location_id = l.id
                 WHERE t.location_id IS NULL'
            );

            $missing = $apps->query(
                'SELECT COUNT(*) AS total FROM ' . $table . ' WHERE location_id IS NULL'
            )->getRowArray();

            if ((int) ($missing['total'] ?? 0) > 0) {
                throw new RuntimeException(
                    'Inventory migration aborted: ' . $table
                    . ' has rows without a resolvable default location.'
                );
            }

            $apps->query(
                'ALTER TABLE ' . $table . ' MODIFY location_id BIGINT UNSIGNED NOT NULL'
            );
        }

        // A batch is shared across locations; this table stores its per-location
        // quantities. Seed the current single-location balances exactly once.
        $apps->query(
            'INSERT INTO inventory_balances
                (organization_id, organization_unit_id, location_id, product_id,
                 batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                 unit_cost, created_at, updated_at)
             SELECT pb.organization_id, pb.organization_unit_id, l.id, pb.product_id,
                    pb.id, pb.quantity_remaining, 0, pb.quantity_remaining,
                    pb.unit_cost, NOW(), NOW()
             FROM product_batches pb
             INNER JOIN inventory_locations l
                ON l.organization_id = pb.organization_id
               AND l.organization_unit_id = pb.organization_unit_id
               AND l.is_default = 1 AND l.is_active = 1
             LEFT JOIN inventory_balances ib
                ON ib.organization_id = pb.organization_id
               AND ib.organization_unit_id = pb.organization_unit_id
               AND ib.batch_id = pb.id
             WHERE ib.id IS NULL AND pb.quantity_remaining > 0'
        );

        $mismatch = $apps->query(
            'SELECT pb.id
             FROM product_batches pb
             INNER JOIN inventory_balances ib
                ON ib.organization_id = pb.organization_id
               AND ib.organization_unit_id = pb.organization_unit_id
               AND ib.batch_id = pb.id
             GROUP BY pb.id, pb.quantity_remaining
             HAVING ABS(pb.quantity_remaining - SUM(ib.quantity_on_hand)) > 0.001
             LIMIT 1'
        )->getRowArray();

        if ($mismatch !== null) {
            throw new RuntimeException(
                'Inventory migration aborted: location balances do not reconcile '
                . 'with product_batches.quantity_remaining for batch '
                . (int) $mismatch['id'] . '. Reconcile this batch before retrying.'
            );
        }

        $this->enforceSingleActiveDefaultLocation($apps);
        $this->ensureIndex($apps, 'stock_movements', 'idx_sm_location_batch_date',
            'ALTER TABLE stock_movements ADD INDEX idx_sm_location_batch_date '
            . '(organization_id, organization_unit_id, location_id, batch_id, movement_date)');
        $this->ensureIndex($apps, 'inventory_balances', 'idx_inventory_balance_fefo',
            'ALTER TABLE inventory_balances ADD INDEX idx_inventory_balance_fefo '
            . '(organization_id, organization_unit_id, location_id, product_id, quantity_available, batch_id)');

        $this->createTransferTables($apps);

        // Composite keys make location ownership enforceable at the database
        // boundary, not only by application filters.
        $this->ensureIndex($apps, 'inventory_locations', 'uq_inventory_location_identity',
            'ALTER TABLE inventory_locations ADD UNIQUE KEY uq_inventory_location_identity '
            . '(id, organization_id, organization_unit_id)');
        $this->ensureIndex($apps, 'product_batches', 'uq_product_batches_identity',
            'ALTER TABLE product_batches ADD UNIQUE KEY uq_product_batches_identity '
            . '(id, organization_id, organization_unit_id)');

        foreach (['sales', 'goods_receipts', 'stock_opnames', 'stock_movements'] as $table) {
            $this->assertLocationTenantIntegrity($apps, $table);
            $this->ensureForeignKey(
                $apps, $table, 'fk_' . $table . '_location_tenant',
                'ALTER TABLE ' . $table . ' ADD CONSTRAINT fk_' . $table . '_location_tenant '
                . 'FOREIGN KEY (location_id, organization_id, organization_unit_id) '
                . 'REFERENCES inventory_locations (id, organization_id, organization_unit_id)'
            );
        }

        $orphanBalance = $apps->query(
            'SELECT ib.id
             FROM inventory_balances ib
             LEFT JOIN inventory_locations l
               ON l.id = ib.location_id
              AND l.organization_id = ib.organization_id
              AND l.organization_unit_id = ib.organization_unit_id
             LEFT JOIN product_batches pb
               ON pb.id = ib.batch_id
              AND pb.organization_id = ib.organization_id
              AND pb.organization_unit_id = ib.organization_unit_id
              AND pb.product_id = ib.product_id
             WHERE l.id IS NULL OR pb.id IS NULL
             LIMIT 1'
        )->getRowArray();

        if ($orphanBalance !== null) {
            throw new RuntimeException(
                'Inventory migration aborted: inventory balance row '
                . $orphanBalance['id'] . ' has an invalid location or batch tenant reference.'
            );
        }

        $this->ensureForeignKey(
            $apps, 'inventory_balances', 'fk_inventory_balance_location_tenant',
            'ALTER TABLE inventory_balances ADD CONSTRAINT fk_inventory_balance_location_tenant '
            . 'FOREIGN KEY (location_id, organization_id, organization_unit_id) '
            . 'REFERENCES inventory_locations (id, organization_id, organization_unit_id)'
        );
        $this->ensureForeignKey(
            $apps, 'inventory_balances', 'fk_inventory_balance_batch_tenant',
            'ALTER TABLE inventory_balances ADD CONSTRAINT fk_inventory_balance_batch_tenant '
            . 'FOREIGN KEY (batch_id, organization_id, organization_unit_id) '
            . 'REFERENCES product_batches (id, organization_id, organization_unit_id)'
        );
        $this->ensureForeignKey(
            $apps, 'inventory_transfers', 'fk_inventory_transfer_from_tenant',
            'ALTER TABLE inventory_transfers ADD CONSTRAINT fk_inventory_transfer_from_tenant '
            . 'FOREIGN KEY (from_location_id, organization_id, organization_unit_id) '
            . 'REFERENCES inventory_locations (id, organization_id, organization_unit_id)'
        );
        $this->ensureForeignKey(
            $apps, 'inventory_transfers', 'fk_inventory_transfer_to_tenant',
            'ALTER TABLE inventory_transfers ADD CONSTRAINT fk_inventory_transfer_to_tenant '
            . 'FOREIGN KEY (to_location_id, organization_id, organization_unit_id) '
            . 'REFERENCES inventory_locations (id, organization_id, organization_unit_id)'
        );
        $this->ensureForeignKey(
            $apps, 'inventory_transfer_items', 'fk_inventory_transfer_item_header',
            'ALTER TABLE inventory_transfer_items ADD CONSTRAINT fk_inventory_transfer_item_header '
            . 'FOREIGN KEY (transfer_id) REFERENCES inventory_transfers (id)'
        );
        $this->ensureForeignKey(
            $apps, 'inventory_transfer_items', 'fk_inventory_transfer_item_batch',
            'ALTER TABLE inventory_transfer_items ADD CONSTRAINT fk_inventory_transfer_item_batch '
            . 'FOREIGN KEY (batch_id) REFERENCES product_batches (id)'
        );
    }

    private function assertTableExists(BaseConnection $db, string $table): void
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) !== 1) {
            throw new RuntimeException('Inventory migration aborted: table ' . $table . ' is missing.');
        }
    }

    private function ensureColumn(
        BaseConnection $db,
        string $table,
        string $column,
        string $definition
    ): void {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) === 0) {
            $db->query('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
        }
    }

    private function assertSingleActiveDefaultLocations(BaseConnection $db): void
    {
        $duplicate = $db->query(
            'SELECT organization_id, organization_unit_id
             FROM inventory_locations
             WHERE is_default = 1 AND is_active = 1
             GROUP BY organization_id, organization_unit_id
             HAVING COUNT(*) > 1 LIMIT 1'
        )->getRowArray();

        if ($duplicate !== null) {
            throw new RuntimeException(
                'Inventory migration aborted: more than one active default location '
                . 'exists for organization ' . $duplicate['organization_id']
                . ' / unit ' . $duplicate['organization_unit_id'] . '.'
            );
        }

        $missing = $db->query(
            'SELECT DISTINCT organization_id, organization_unit_id
             FROM inventory_locations
             GROUP BY organization_id, organization_unit_id
             HAVING SUM(is_default = 1 AND is_active = 1) <> 1
             LIMIT 1'
        )->getRowArray();

        if ($missing !== null) {
            throw new RuntimeException(
                'Inventory migration aborted: every configured unit must have '
                . 'exactly one active default location.'
            );
        }
    }

    private function enforceSingleActiveDefaultLocation(BaseConnection $db): void
    {
        $column = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = "inventory_locations"
               AND COLUMN_NAME = "active_default_scope"'
        )->getRowArray();

        if ((int) ($column['total'] ?? 0) === 0) {
            $db->query(
                'ALTER TABLE inventory_locations
                 ADD COLUMN active_default_scope TINYINT
                 GENERATED ALWAYS AS (
                    IF(is_default = 1 AND is_active = 1, 1, NULL)
                 ) STORED'
            );
        }

        $this->ensureIndex($db, 'inventory_locations', 'uq_inventory_one_active_default',
            'ALTER TABLE inventory_locations ADD UNIQUE KEY '
            . 'uq_inventory_one_active_default '
            . '(organization_id, organization_unit_id, active_default_scope)');
    }

    private function ensureIndex(BaseConnection $db, string $table, string $index, string $sql): void
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) === 0) {
            $db->query($sql);
        }
    }

    private function assertLocationTenantIntegrity(BaseConnection $db, string $table): void
    {
        $row = $db->query(
            'SELECT t.id FROM ' . $table . ' t
             LEFT JOIN inventory_locations l
               ON l.id = t.location_id
              AND l.organization_id = t.organization_id
              AND l.organization_unit_id = t.organization_unit_id
             WHERE l.id IS NULL LIMIT 1'
        )->getRowArray();

        if ($row !== null) {
            throw new RuntimeException(
                'Inventory migration aborted: ' . $table . ' row ' . $row['id']
                . ' references a location outside its organization/unit.'
            );
        }
    }

    private function ensureForeignKey(
        BaseConnection $db,
        string $table,
        string $constraint,
        string $sql
    ): void {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?
               AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$table, $constraint]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) === 0) {
            $db->query($sql);
        }
    }

    private function createTransferTables(BaseConnection $db): void
    {
        $db->query(
            "CREATE TABLE IF NOT EXISTS inventory_transfers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                transfer_number VARCHAR(40) NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                from_location_id BIGINT UNSIGNED NOT NULL,
                to_location_id BIGINT UNSIGNED NOT NULL,
                transfer_date DATETIME NOT NULL,
                status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft',
                notes TEXT NULL,
                created_by BIGINT UNSIGNED NULL,
                posted_by BIGINT UNSIGNED NULL,
                posted_at DATETIME NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_inventory_transfer_number (organization_id, organization_unit_id, transfer_number),
                KEY idx_inventory_transfer_status (organization_id, organization_unit_id, status, transfer_date),
                KEY idx_inventory_transfer_from (from_location_id),
                KEY idx_inventory_transfer_to (to_location_id),
                CONSTRAINT fk_inventory_transfer_from_location
                    FOREIGN KEY (from_location_id) REFERENCES inventory_locations(id),
                CONSTRAINT fk_inventory_transfer_to_location
                    FOREIGN KEY (to_location_id) REFERENCES inventory_locations(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->query(
            "CREATE TABLE IF NOT EXISTS inventory_transfer_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                transfer_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_cost DECIMAL(18,6) NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_inventory_transfer_batch (transfer_id, batch_id),
                KEY idx_inventory_transfer_item_product (product_id, batch_id),
                CONSTRAINT fk_inventory_transfer_item_header
                    FOREIGN KEY (transfer_id) REFERENCES inventory_transfers(id),
                CONSTRAINT fk_inventory_transfer_item_batch
                    FOREIGN KEY (batch_id) REFERENCES product_batches(id),
                CONSTRAINT chk_inventory_transfer_item_quantity CHECK (quantity > 0)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function down(): void
    {
        // Deliberately retain location attribution and transfer history on rollback.
    }
}
