<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSalesInvoiceCustomerPaymentAllocation extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $this->ensureSalesOrderTables($apps);
        $this->copyLegacyCoreSalesData($apps);

        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');

        $apps->query("ALTER TABLE customer_payments
            ADD COLUMN sales_invoice_id BIGINT UNSIGNED NULL AFTER sale_id,
            ADD COLUMN idempotency_key VARCHAR(64) NULL AFTER cashier_shift_id,
            ADD UNIQUE KEY uq_customer_payment_idempotency (organization_id, organization_unit_id, idempotency_key),
            ADD KEY idx_customer_payment_sales_invoice (organization_id, organization_unit_id, sales_invoice_id)");

        $apps->query("ALTER TABLE customer_payment_allocations
            ADD COLUMN sales_invoice_id BIGINT UNSIGNED NULL AFTER sale_id,
            MODIFY COLUMN target_type VARCHAR(20) GENERATED ALWAYS AS (
                CASE
                    WHEN sale_id IS NOT NULL THEN 'sale'
                    WHEN distribution_order_id IS NOT NULL THEN 'distribution'
                    WHEN sales_invoice_id IS NOT NULL THEN 'sales_invoice'
                    ELSE NULL
                END
            ) STORED,
            MODIFY COLUMN target_id BIGINT UNSIGNED GENERATED ALWAYS AS (
                COALESCE(sale_id, distribution_order_id, sales_invoice_id)
            ) STORED,
            ADD KEY idx_customer_payment_allocation_invoice (organization_id, organization_unit_id, sales_invoice_id)");

        $this->createAllocationTriggers($apps, true);
    }

    private function ensureSalesOrderTables($apps): void
    {
        $ddl = [
            "CREATE TABLE IF NOT EXISTS sales_orders (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                order_number VARCHAR(50) NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                order_date DATE NOT NULL,
                requested_delivery_date DATE NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'draft',
                subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
                discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                fulfilled_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                notes TEXT NULL,
                approved_by BIGINT UNSIGNED NULL,
                approved_at DATETIME NULL,
                rejected_by BIGINT UNSIGNED NULL,
                rejected_at DATETIME NULL,
                rejection_reason TEXT NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                updated_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sales_order_number (organization_id, organization_unit_id, order_number),
                KEY idx_sales_order_tenant_status_date (organization_id, organization_unit_id, status, order_date),
                KEY idx_sales_order_customer (organization_id, organization_unit_id, customer_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_order_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_order_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                unit_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                fulfilled_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
                unit_price DECIMAL(18,2) NOT NULL,
                discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                subtotal DECIMAL(18,2) NOT NULL,
                notes TEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sales_order_item_parent (organization_id, organization_unit_id, sales_order_id),
                KEY idx_sales_order_item_product (organization_id, organization_unit_id, product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_order_approvals (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_order_id BIGINT UNSIGNED NOT NULL,
                action VARCHAR(16) NOT NULL,
                actor_id BIGINT UNSIGNED NOT NULL,
                notes TEXT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sales_order_approval_history (organization_id, organization_unit_id, sales_order_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_order_reservations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_order_id BIGINT UNSIGNED NOT NULL,
                sales_order_item_id BIGINT UNSIGNED NOT NULL,
                inventory_balance_id BIGINT UNSIGNED NOT NULL,
                location_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NULL,
                reserved_quantity DECIMAL(18,3) NOT NULL,
                fulfilled_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
                released_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
                status VARCHAR(16) NOT NULL DEFAULT 'active',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sales_reservation_order_item (organization_id, organization_unit_id, sales_order_id, sales_order_item_id),
                KEY idx_sales_reservation_balance (inventory_balance_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_fulfillments (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_order_id BIGINT UNSIGNED NOT NULL,
                fulfillment_number VARCHAR(50) NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'posted',
                fulfilled_at DATETIME NOT NULL,
                notes TEXT NULL,
                idempotency_key VARCHAR(128) NOT NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sales_fulfillment_number (organization_id, organization_unit_id, fulfillment_number),
                UNIQUE KEY uq_sales_fulfillment_idempotency (organization_id, organization_unit_id, idempotency_key),
                KEY idx_sales_fulfillment_order (organization_id, organization_unit_id, sales_order_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_fulfillment_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_fulfillment_id BIGINT UNSIGNED NOT NULL,
                sales_order_item_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                batch_id BIGINT UNSIGNED NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_price DECIMAL(18,2) NOT NULL,
                discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sales_fulfillment_item_parent (organization_id, organization_unit_id, sales_fulfillment_id),
                KEY idx_sales_fulfillment_item_order (organization_id, organization_unit_id, sales_order_item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_invoices (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_order_id BIGINT UNSIGNED NOT NULL,
                sales_fulfillment_id BIGINT UNSIGNED NOT NULL,
                invoice_number VARCHAR(50) NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                invoice_date DATE NOT NULL,
                due_date DATE NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'unpaid',
                subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
                discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sales_invoice_number (organization_id, organization_unit_id, invoice_number),
                UNIQUE KEY uq_sales_invoice_fulfillment (organization_id, organization_unit_id, sales_fulfillment_id),
                KEY idx_sales_invoice_customer (organization_id, organization_unit_id, customer_id, invoice_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS sales_invoice_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                sales_invoice_id BIGINT UNSIGNED NOT NULL,
                sales_fulfillment_item_id BIGINT UNSIGNED NOT NULL,
                sales_order_item_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                quantity DECIMAL(18,3) NOT NULL,
                unit_price DECIMAL(18,2) NOT NULL,
                discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                subtotal DECIMAL(18,2) NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sales_invoice_item_parent (organization_id, organization_unit_id, sales_invoice_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($ddl as $statement) $apps->query($statement);
    }

    private function copyLegacyCoreSalesData($apps): void
    {
        $core = Database::connect('default');
        $coreName = $core->getDatabase();
        $tables = [
            'sales_orders' => 'id, organization_id, organization_unit_id, order_number, customer_id, location_id, order_date, requested_delivery_date, status, subtotal, discount_amount, tax_amount, total_amount, fulfilled_amount, notes, approved_by, approved_at, rejected_by, rejected_at, rejection_reason, created_by, updated_by, created_at, updated_at',
            'sales_order_items' => 'id, organization_id, organization_unit_id, sales_order_id, product_id, unit_id, quantity, fulfilled_quantity, unit_price, discount_amount, subtotal, notes, created_at, updated_at',
            'sales_order_approvals' => 'id, organization_id, organization_unit_id, sales_order_id, action, actor_id, notes, created_at',
            'sales_order_reservations' => 'id, organization_id, organization_unit_id, sales_order_id, sales_order_item_id, inventory_balance_id, location_id, product_id, batch_id, reserved_quantity, fulfilled_quantity, released_quantity, status, created_at, updated_at',
            'sales_fulfillments' => 'id, organization_id, organization_unit_id, sales_order_id, fulfillment_number, status, fulfilled_at, notes, idempotency_key, created_by, created_at, updated_at',
            'sales_fulfillment_items' => 'id, organization_id, organization_unit_id, sales_fulfillment_id, sales_order_item_id, product_id, batch_id, quantity, unit_price, created_at',
            'sales_invoices' => 'id, organization_id, organization_unit_id, sales_order_id, sales_fulfillment_id, invoice_number, customer_id, invoice_date, due_date, status, subtotal, discount_amount, tax_amount, total_amount, paid_amount, created_by, created_at, updated_at',
            'sales_invoice_items' => 'id, organization_id, organization_unit_id, sales_invoice_id, sales_fulfillment_item_id, sales_order_item_id, product_id, quantity, unit_price, subtotal, created_at',
        ];
        foreach ($tables as $table => $columnList) {
            if (!$core->tableExists($table) || !$apps->tableExists($table)) continue;
            if ($core->fieldExists('discount_amount', $table) && $apps->fieldExists('discount_amount', $table)) {
                if ($table === 'sales_fulfillment_items') {
                    $columnList = str_replace('unit_price, created_at', 'unit_price, discount_amount, created_at', $columnList);
                } elseif ($table === 'sales_invoice_items') {
                    $columnList = str_replace('unit_price, subtotal', 'unit_price, discount_amount, subtotal', $columnList);
                }
            }
            $apps->query("INSERT IGNORE INTO {$table} ({$columnList}) SELECT {$columnList} FROM {$coreName}.{$table}");
        }
    }

    private function createAllocationTriggers($apps, bool $allowSalesInvoice): void
    {
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');
        $targetCheck = $allowSalesInvoice
            ? "(NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL AND NEW.sales_invoice_id IS NULL)
                OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)
                OR (NEW.sale_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)
                OR (NEW.distribution_order_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)"
            : "(NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL)
                OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)";
        foreach (['INSERT', 'UPDATE'] as $operation) {
            $trigger = $operation === 'INSERT' ? 'trg_cpa_validate_before_insert' : 'trg_cpa_validate_before_update';
            $apps->query("CREATE TRIGGER {$trigger} BEFORE {$operation} ON customer_payment_allocations
                FOR EACH ROW
                BEGIN
                    IF ({$targetCheck}) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                    END IF;
                    IF NEW.allocated_amount <= 0 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');
        $apps->query("ALTER TABLE customer_payment_allocations
            DROP INDEX idx_customer_payment_allocation_invoice,
            DROP COLUMN sales_invoice_id,
            MODIFY COLUMN target_type VARCHAR(20) GENERATED ALWAYS AS (
                CASE WHEN sale_id IS NOT NULL THEN 'sale'
                     WHEN distribution_order_id IS NOT NULL THEN 'distribution'
                END
            ) STORED,
            MODIFY COLUMN target_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(sale_id, distribution_order_id)) STORED");
        $apps->query("ALTER TABLE customer_payments
            DROP INDEX uq_customer_payment_idempotency,
            DROP INDEX idx_customer_payment_sales_invoice,
            DROP COLUMN idempotency_key,
            DROP COLUMN sales_invoice_id");
        $this->createAllocationTriggers($apps, false);
    }
}
