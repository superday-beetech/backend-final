<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Adds location attribution to stock movements and ensures the inventory
 * location/balance projection tables exist in the apps database.
 * Existing rows and tenant master data are preserved.
 */
final class AddInventoryLocationBalanceSupport extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("
            CREATE TABLE IF NOT EXISTS inventory_locations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                location_code VARCHAR(40) NOT NULL,
                location_name VARCHAR(120) NOT NULL,
                location_type ENUM('warehouse','store','rack','transit','other') NOT NULL DEFAULT 'warehouse',
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                notes TEXT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_inventory_location_code (organization_id, organization_unit_id, location_code),
                KEY idx_inventory_locations_tenant (organization_id, organization_unit_id, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $apps->query("
            CREATE TABLE IF NOT EXISTS inventory_balances (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                quantity_on_hand DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                quantity_reserved DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                quantity_available DECIMAL(18,3) NOT NULL DEFAULT 0.000,
                unit_cost DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_inventory_balance (organization_id, organization_unit_id, location_id, product_id, batch_id),
                KEY idx_inventory_balance_product (organization_id, organization_unit_id, product_id),
                KEY idx_inventory_balance_location (location_id, product_id),
                KEY idx_inventory_balance_batch (batch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!$this->fieldExists($apps, 'stock_movements', 'location_id')) {
            $apps->query(
                'ALTER TABLE stock_movements ADD COLUMN location_id BIGINT UNSIGNED NULL AFTER organization_unit_id'
            );
        }

        if (!$this->indexExists($apps, 'stock_movements', 'idx_stock_movements_location')) {
            $apps->query(
                'ALTER TABLE stock_movements ADD KEY idx_stock_movements_location (organization_id, organization_unit_id, location_id, movement_date)'
            );
        }

        // Backfill legacy movements and batch balances only where the tenant
        // has exactly one active default location. Re-running is safe.
        $apps->query("
            UPDATE stock_movements sm
            INNER JOIN (
                SELECT organization_id, organization_unit_id, MIN(id) AS location_id
                FROM inventory_locations
                WHERE is_default = 1 AND is_active = 1
                GROUP BY organization_id, organization_unit_id
                HAVING COUNT(*) = 1
            ) loc
                ON loc.organization_id = sm.organization_id
               AND loc.organization_unit_id = sm.organization_unit_id
            SET sm.location_id = loc.location_id
            WHERE sm.location_id IS NULL
        ");

        $apps->query("
            INSERT INTO inventory_balances
                (organization_id, organization_unit_id, location_id, product_id,
                 batch_id, quantity_on_hand, quantity_reserved, quantity_available,
                 unit_cost, created_at, updated_at)
            SELECT
                pb.organization_id,
                pb.organization_unit_id,
                loc.location_id,
                pb.product_id,
                pb.id,
                pb.quantity_remaining,
                0,
                pb.quantity_remaining,
                pb.unit_cost,
                NOW(),
                NOW()
            FROM product_batches pb
            INNER JOIN (
                SELECT organization_id, organization_unit_id, MIN(id) AS location_id
                FROM inventory_locations
                WHERE is_default = 1 AND is_active = 1
                GROUP BY organization_id, organization_unit_id
                HAVING COUNT(*) = 1
            ) loc
                ON loc.organization_id = pb.organization_id
               AND loc.organization_unit_id = pb.organization_unit_id
            ON DUPLICATE KEY UPDATE
                quantity_on_hand = VALUES(quantity_on_hand),
                quantity_available = GREATEST(
                    VALUES(quantity_on_hand) - quantity_reserved, 0
                ),
                unit_cost = VALUES(unit_cost),
                updated_at = VALUES(updated_at)
        ");
    }

    public function down(): void
    {
        // Intentionally non-destructive: these tables/columns are part of the
        // canonical cakra_apps schema and may predate this migration or contain
        // operational data. Rollback must not silently erase location history.
    }

    private function fieldExists($db, string $table, string $field): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $field]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists($db, string $table, string $index): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }
}
