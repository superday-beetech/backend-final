<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Generic stock adjustment documents, independent from stock opname.
 * Operational data is preserved on rollback.
 */
final class CreateInventoryAdjustments extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("
            CREATE TABLE IF NOT EXISTS stock_adjustments (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                adjustment_number VARCHAR(40) NOT NULL,
                adjustment_date DATE NOT NULL,
                status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft',
                reason VARCHAR(120) NOT NULL,
                notes TEXT NULL,
                total_gain_value DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                total_loss_value DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                created_by BIGINT UNSIGNED NOT NULL,
                posted_by BIGINT UNSIGNED NULL,
                posted_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_stock_adjustments_number (organization_id, organization_unit_id, adjustment_number),
                KEY idx_stock_adjustments_tenant_date (organization_id, organization_unit_id, adjustment_date),
                KEY idx_stock_adjustments_location_status (location_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $apps->query("
            CREATE TABLE IF NOT EXISTS stock_adjustment_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                stock_adjustment_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NULL,
                serial_number VARCHAR(120) NULL,
                tracking_method ENUM('none','lot','serial') NOT NULL,
                direction ENUM('in','out') NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_cost DECIMAL(18,6) NULL,
                cost_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                notes VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_stock_adjustment_items_header (stock_adjustment_id, id),
                KEY idx_stock_adjustment_items_product (product_id, batch_id),
                CONSTRAINT chk_stock_adjustment_item_quantity CHECK (quantity > 0),
                CONSTRAINT chk_stock_adjustment_item_cost CHECK (unit_cost IS NULL OR unit_cost >= 0)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        // Keep adjustment documents, stock references and accounting history.
    }
}
