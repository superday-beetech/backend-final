<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Completes the generic inventory ledger foundation.
 *
 * NULL batch_id is the canonical identity for non-lot inventory. A generated
 * batch_key keeps the location/product balance unique because MySQL unique
 * indexes otherwise permit multiple NULL values.
 */
final class GeneralizeInventoryLedger extends Migration
{
    private const BATCH_FOREIGN_KEYS = [
        'inventory_balances' => ['fk_inventory_balance_batch_tenant', 'batch_id, product_id, organization_id, organization_unit_id', 'id, product_id, organization_id, organization_unit_id'],
        'stock_movements' => ['fk_stock_movements_batch_tenant', 'batch_id, product_id, organization_id, organization_unit_id', 'id, product_id, organization_id, organization_unit_id'],
        'inventory_transfer_items' => ['fk_inventory_transfer_item_batch_tenant', 'batch_id, product_id, organization_id, organization_unit_id', 'id, product_id, organization_id, organization_unit_id'],
        'stock_opname_items' => ['fk_stock_opname_items_batch_tenant', 'batch_id, product_id, organization_id, organization_unit_id', 'id, product_id, organization_id, organization_unit_id'],
        'delivery_items' => ['fk_delivery_items_batch_tenant', 'batch_id, organization_id, organization_unit_id', 'id, organization_id, organization_unit_id'],
        'purchase_return_items' => ['fk_purchase_return_items_batch_tenant', 'batch_id, organization_id, organization_unit_id', 'id, organization_id, organization_unit_id'],
        'sales_return_items' => ['fk_sales_return_items_batch_tenant', 'batch_id, organization_id, organization_unit_id', 'id, organization_id, organization_unit_id'],
    ];

    public function up(): void
    {
        $apps = Database::connect('apps');

        // Older operational child tables do not carry tenant columns. Copy the
        // immutable tenant identity from their owning document before adding
        // tenant-safe composite batch foreign keys.
        foreach ([
            ['delivery_items', 'delivery_id', 'deliveries'],
            ['purchase_return_items', 'purchase_return_id', 'purchase_returns'],
            ['sales_return_items', 'sales_return_id', 'sales_returns'],
            ['stock_opname_items', 'stock_opname_id', 'stock_opnames'],
        ] as [$childTable, $parentColumn, $parentTable]) {
            $this->ensureChildTenantIdentity($apps, $childTable, $parentColumn, $parentTable);
        }

        if ($apps->tableExists('product_inventory_settings')
            && !$apps->fieldExists('issue_strategy', 'product_inventory_settings')) {
            $apps->query("
                ALTER TABLE product_inventory_settings
                ADD COLUMN issue_strategy ENUM('fifo','fefo','manual') NULL DEFAULT NULL
                AFTER costing_method
            ");
        }

        // Global defaults are definitions in the existing core tbl_settings.
        // Organization/unit overrides are resolved by OrganizationSettingModel.
        $core = Database::connect();
        if ($core->tableExists('tbl_settings')) {
            $defaults = [
                ['inventory.tracking_method', 'lot', 'Tracking Persediaan', "none|Tanpa lot\nlot|Lot\nserial|Serial"],
                ['inventory.issue_strategy', 'fifo', 'Strategi Pengeluaran', "fifo|FIFO\nfefo|FEFO\nmanual|Manual"],
                ['inventory.costing_method', 'fifo', 'Metode Costing', "fifo|FIFO\nweighted_average|Weighted Average"],
                ['inventory.requires_expiry', '0', 'Wajib Expiry', "0|Tidak\n1|Ya"],
                ['inventory.allow_negative_stock', '0', 'Izinkan Stok Negatif', '0|Tidak\n1|Ya'],
                ['inventory.stock_managed', '1', 'Kelola Persediaan', '0|Tidak\n1|Ya'],
            ];

            foreach ($defaults as [$name, $value, $label, $options]) {
                $exists = $core->table('tbl_settings')
                    ->where('name', $name)
                    ->where('organization_id', null)
                    ->where('unit_id', null)
                    ->where('deleted', 0)
                    ->countAllResults();

                if ($exists === 0) {
                    $core->table('tbl_settings')->insert([
                        'name' => $name,
                        'organization_id' => null,
                        'unit_id' => null,
                        'input_type' => 'dropdown',
                        'options' => $options,
                        'show_editor' => '0',
                        'label' => $label,
                        'value' => $value,
                        'class' => '',
                        'validation' => '',
                        'sort_order' => 1,
                        'created_at' => date('Y-m-d H:i:s'),
                        'type' => 'inventory',
                        'deleted' => 0,
                    ]);
                }
            }
        }

        $apps->query("
            CREATE TABLE IF NOT EXISTS inventory_layers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NULL,
                quantity_on_hand DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                unit_cost DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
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
                )
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // MySQL requires an exact unique referenced key for each tenant-safe composite FK.
        // The primary key on id alone is not sufficient for these composite references.
        if ($apps->tableExists('product_batches')) {
            if (!$this->indexExists($apps, 'product_batches', 'uq_product_batches_tenant_product_identity')) {
                $apps->query(
                    'ALTER TABLE product_batches
                     ADD UNIQUE KEY uq_product_batches_tenant_product_identity
                     (id, product_id, organization_id, organization_unit_id)'
                );
            }
            if (!$this->indexExists($apps, 'product_batches', 'uq_product_batches_tenant_identity')) {
                $apps->query(
                    'ALTER TABLE product_batches
                     ADD UNIQUE KEY uq_product_batches_tenant_identity
                     (id, organization_id, organization_unit_id)'
                );
            }
        }

        // Normalize the old 0 sentinel before enabling nullable composite FKs.
        foreach (self::BATCH_FOREIGN_KEYS as $table => [$foreignKey]) {
            if (!$apps->tableExists($table) || !$apps->fieldExists('batch_id', $table)) {
                continue;
            }

            if ($this->foreignKeyExists($apps, $table, $foreignKey)) {
                $apps->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$foreignKey}`");
            }

            // The legacy schema declares batch_id NOT NULL DEFAULT 0.
            // Make it nullable before converting the sentinel, otherwise MySQL rejects the UPDATE.
            $apps->query("ALTER TABLE `{$table}` MODIFY batch_id BIGINT UNSIGNED NULL DEFAULT NULL");
            $apps->query("UPDATE `{$table}` SET batch_id = NULL WHERE batch_id = 0");
        }

        if ($apps->tableExists('inventory_layers')) {
            foreach (['fk_inventory_layers_batch_tenant', 'fk_inventory_layers_location_tenant'] as $foreignKey) {
                if ($this->foreignKeyExists($apps, 'inventory_layers', $foreignKey)) {
                    $apps->query("ALTER TABLE inventory_layers DROP FOREIGN KEY `{$foreignKey}`");
                }
            }
            // Existing installs may still have batch_id NOT NULL DEFAULT 0.
            // Convert the column before normalizing the legacy sentinel.
            $apps->query('ALTER TABLE inventory_layers MODIFY batch_id BIGINT UNSIGNED NULL DEFAULT NULL');
            $apps->query('UPDATE inventory_layers SET batch_id = NULL WHERE batch_id = 0');
            $apps->query("
                ALTER TABLE inventory_layers
                MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                MODIFY organization_id BIGINT UNSIGNED NOT NULL,
                MODIFY organization_unit_id BIGINT UNSIGNED NOT NULL,
                MODIFY location_id BIGINT UNSIGNED NOT NULL,
                MODIFY product_id BIGINT UNSIGNED NOT NULL,
                MODIFY batch_id BIGINT UNSIGNED NULL DEFAULT NULL,
                MODIFY quantity_on_hand DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                MODIFY unit_cost DECIMAL(18,6) NOT NULL
            ");
            if (!$this->indexExists($apps, 'inventory_layers', 'idx_inventory_layers_issue')) {
                $apps->query('ALTER TABLE inventory_layers ADD KEY idx_inventory_layers_issue (organization_id, organization_unit_id, location_id, product_id, batch_id, received_at, id)');
            }
            if (!$this->indexExists($apps, 'inventory_layers', 'idx_inventory_layers_expiry')) {
                $apps->query('ALTER TABLE inventory_layers ADD KEY idx_inventory_layers_expiry (organization_id, organization_unit_id, location_id, product_id, expired_at, received_at, id)');
            }
            if (!$this->indexExists($apps, 'inventory_layers', 'fk_inventory_layers_location_tenant')) {
                $apps->query('ALTER TABLE inventory_layers ADD KEY fk_inventory_layers_location_tenant (location_id, organization_id, organization_unit_id)');
            }
            if (!$this->indexExists($apps, 'inventory_layers', 'fk_inventory_layers_batch_tenant')) {
                $apps->query('ALTER TABLE inventory_layers ADD KEY fk_inventory_layers_batch_tenant (batch_id, product_id, organization_id, organization_unit_id)');
            }
            if (!$this->foreignKeyExists($apps, 'inventory_layers', 'fk_inventory_layers_location_tenant')) {
                $apps->query('ALTER TABLE inventory_layers ADD CONSTRAINT fk_inventory_layers_location_tenant FOREIGN KEY (location_id, organization_id, organization_unit_id) REFERENCES inventory_locations (id, organization_id, organization_unit_id) ON UPDATE RESTRICT ON DELETE RESTRICT');
            }
            if (!$this->foreignKeyExists($apps, 'inventory_layers', 'fk_inventory_layers_batch_tenant')) {
                $apps->query('ALTER TABLE inventory_layers ADD CONSTRAINT fk_inventory_layers_batch_tenant FOREIGN KEY (batch_id, product_id, organization_id, organization_unit_id) REFERENCES product_batches (id, product_id, organization_id, organization_unit_id) ON UPDATE RESTRICT ON DELETE RESTRICT');
            }

            // Backfill any balance quantity not yet represented by a cost layer.
            // Existing layer history is never overwritten or deleted.
            $apps->query("
                INSERT INTO inventory_layers
                    (organization_id, organization_unit_id, location_id, product_id,
                     batch_id, quantity_on_hand, unit_cost, received_at, expired_at,
                     created_at, updated_at)
                SELECT
                    ib.organization_id,
                    ib.organization_unit_id,
                    ib.location_id,
                    ib.product_id,
                    ib.batch_id,
                    GREATEST(ib.quantity_on_hand - COALESCE(layer_totals.layer_quantity, 0), 0),
                    ib.unit_cost,
                    COALESCE(pb.created_at, NOW()),
                    pb.expired_at,
                    NOW(),
                    NOW()
                FROM inventory_balances ib
                LEFT JOIN (
                    SELECT organization_id, organization_unit_id, location_id, product_id,
                           COALESCE(batch_id, 0) AS batch_key,
                           SUM(quantity_on_hand) AS layer_quantity
                    FROM inventory_layers
                    GROUP BY organization_id, organization_unit_id, location_id, product_id,
                             COALESCE(batch_id, 0)
                ) layer_totals
                  ON layer_totals.organization_id = ib.organization_id
                 AND layer_totals.organization_unit_id = ib.organization_unit_id
                 AND layer_totals.location_id = ib.location_id
                 AND layer_totals.product_id = ib.product_id
                 AND layer_totals.batch_key = COALESCE(ib.batch_id, 0)
                LEFT JOIN product_batches pb
                  ON pb.id = ib.batch_id
                 AND pb.product_id = ib.product_id
                 AND pb.organization_id = ib.organization_id
                 AND pb.organization_unit_id = ib.organization_unit_id
                WHERE ib.quantity_on_hand - COALESCE(layer_totals.layer_quantity, 0) > 0.0005
            ");
        }

        if ($apps->tableExists('inventory_balances')) {
            if ($this->indexExists($apps, 'inventory_balances', 'uq_inventory_balance')) {
                $apps->query('ALTER TABLE inventory_balances DROP INDEX uq_inventory_balance');
            }

            if (!$apps->fieldExists('batch_key', 'inventory_balances')) {
                $apps->query("
                    ALTER TABLE inventory_balances
                    ADD COLUMN batch_key BIGINT UNSIGNED
                    GENERATED ALWAYS AS (COALESCE(batch_id, 0)) STORED
                    AFTER batch_id
                ");
            }

            if (!$this->indexExists($apps, 'inventory_balances', 'uq_inventory_balance_identity')) {
                $apps->query("
                    ALTER TABLE inventory_balances
                    ADD UNIQUE KEY uq_inventory_balance_identity
                    (organization_id, organization_unit_id, location_id, product_id, batch_key)
                ");
            }

            // Restore the optional tenant-safe batch reference after nullable conversion.
            if (!$this->foreignKeyExists($apps, 'inventory_balances', 'fk_inventory_balance_batch_tenant')) {
                $apps->query("
                    ALTER TABLE inventory_balances
                    ADD CONSTRAINT fk_inventory_balance_batch_tenant
                    FOREIGN KEY (batch_id, product_id, organization_id, organization_unit_id)
                    REFERENCES product_batches (id, product_id, organization_id, organization_unit_id)
                    ON UPDATE RESTRICT ON DELETE RESTRICT
                ");
            }
        }

        foreach (self::BATCH_FOREIGN_KEYS as $table => [$foreignKey, $columns, $references]) {
            if ($table === 'inventory_balances' || !$apps->tableExists($table)) {
                continue;
            }

            if (!$this->foreignKeyExists($apps, $table, $foreignKey)) {
                $apps->query("
                    ALTER TABLE `{$table}`
                    ADD CONSTRAINT `{$foreignKey}`
                    FOREIGN KEY ({$columns})
                    REFERENCES product_batches ({$references})
                    ON UPDATE RESTRICT ON DELETE RESTRICT
                ");
            }
        }
        // A nullable batch_id is not unique in a MySQL composite unique index.
        // Use a generated sentinel key together with product identity so a
        // transfer/opname can contain one no-lot line per product.
        $this->ensureNullableItemIdentity(
            $apps,
            'inventory_transfer_items',
            'uq_inventory_transfer_batch',
            'batch_key',
            'uq_inventory_transfer_item_identity',
            'transfer_id'
        );
        $this->ensureNullableItemIdentity(
            $apps,
            'stock_opname_items',
            'stock_opname_id_batch_id',
            'batch_key',
            'uq_stock_opname_item_identity',
            'stock_opname_id'
        );

    }


    private function ensureChildTenantIdentity(
        BaseConnection $apps,
        string $childTable,
        string $parentColumn,
        string $parentTable
    ): void {
        if (!$apps->tableExists($childTable)) {
            return;
        }

        if (!$apps->tableExists($parentTable)) {
            throw new RuntimeException(
                'Inventory migration: required parent table is missing: ' . $parentTable
            );
        }

        // Do not silently assign tenant ownership to orphaned or inconsistent
        // child rows. Stop before changing this table if the source is unclear.
        $tenantMismatch = [];
        if ($apps->fieldExists('organization_id', $childTable)) {
            $tenantMismatch[] = '(child.organization_id IS NOT NULL AND child.organization_id <> parent.organization_id)';
        }
        if ($apps->fieldExists('organization_unit_id', $childTable)) {
            $tenantMismatch[] = '(child.organization_unit_id IS NOT NULL AND child.organization_unit_id <> parent.organization_unit_id)';
        }
        $tenantMismatchSql = $tenantMismatch === []
            ? ''
            : ' OR ' . implode(' OR ', $tenantMismatch);

        $invalid = $apps->query(
            "SELECT COUNT(*) AS total
             FROM `{$childTable}` child
             LEFT JOIN `{$parentTable}` parent
               ON parent.id = child.`{$parentColumn}`
             WHERE parent.id IS NULL{$tenantMismatchSql}"
        )->getRowArray();

        if ((int) ($invalid['total'] ?? 0) > 0) {
            throw new RuntimeException(
                'Inventory migration: orphaned or cross-tenant rows found in ' . $childTable
            );
        }

        if (!$apps->fieldExists('organization_id', $childTable)) {
            $apps->query(
                "ALTER TABLE `{$childTable}`
                 ADD COLUMN organization_id BIGINT UNSIGNED NULL AFTER `{$parentColumn}`"
            );
        }

        if (!$apps->fieldExists('organization_unit_id', $childTable)) {
            $apps->query(
                "ALTER TABLE `{$childTable}`
                 ADD COLUMN organization_unit_id BIGINT UNSIGNED NULL AFTER organization_id"
            );
        }

        $apps->query(
            "UPDATE `{$childTable}` child
             INNER JOIN `{$parentTable}` parent
               ON parent.id = child.`{$parentColumn}`
             SET child.organization_id = parent.organization_id,
                 child.organization_unit_id = parent.organization_unit_id
             WHERE child.organization_id IS NULL
                OR child.organization_unit_id IS NULL"
        );

        $apps->query(
            "ALTER TABLE `{$childTable}`
             MODIFY organization_id BIGINT UNSIGNED NOT NULL,
             MODIFY organization_unit_id BIGINT UNSIGNED NOT NULL"
        );
    }

    private function ensureNullableItemIdentity(
        BaseConnection $apps,
        string $table,
        string $legacyIndex,
        string $generatedColumn,
        string $uniqueIndex,
        string $documentColumn
    ): void {
        if (!$apps->tableExists($table) || !$apps->fieldExists('batch_id', $table)) {
            return;
        }

        if (!$apps->fieldExists($generatedColumn, $table)) {
            $apps->query(
                "ALTER TABLE `{$table}`
                 ADD COLUMN `{$generatedColumn}` BIGINT UNSIGNED
                 GENERATED ALWAYS AS (COALESCE(batch_id, 0)) STORED"
            );
        }

        $duplicates = $apps->query(
            "SELECT COUNT(*) AS total
             FROM (
                 SELECT `{$documentColumn}`, product_id, `{$generatedColumn}`
                 FROM `{$table}`
                 GROUP BY `{$documentColumn}`, product_id, `{$generatedColumn}`
                 HAVING COUNT(*) > 1
             ) duplicate_rows"
        )->getRowArray();

        if ((int) ($duplicates['total'] ?? 0) > 0) {
            throw new RuntimeException(
                'Inventory migration: duplicate product/lot identity exists in ' . $table
                . '; resolve duplicate document lines before applying the unique index.'
            );
        }

        if ($this->indexExists($apps, $table, $legacyIndex)) {
            $apps->query("ALTER TABLE `{$table}` DROP INDEX `{$legacyIndex}`");
        }

        if (!$this->indexExists($apps, $table, $uniqueIndex)) {
            $apps->query(
                "ALTER TABLE `{$table}`
                 ADD UNIQUE KEY `{$uniqueIndex}`
                 (`{$documentColumn}`, product_id, `{$generatedColumn}`)"
            );
        }
    }

    public function down(): void
    {
        // Non-destructive by design: NULL lot identity and layer history may
        // already be referenced by operational movements and valuation records.
    }

    private function indexExists(BaseConnection $db, string $table, string $index): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function foreignKeyExists(BaseConnection $db, string $table, string $foreignKey): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
               AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$table, $foreignKey]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }
}
