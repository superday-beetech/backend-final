<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreateSalesOrderWorkflow extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("CREATE TABLE IF NOT EXISTS sales_orders (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_order_items (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_order_approvals (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_order_reservations (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_fulfillments (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_fulfillment_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            sales_fulfillment_id BIGINT UNSIGNED NOT NULL,
            sales_order_item_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            batch_id BIGINT UNSIGNED NULL,
            quantity DECIMAL(18,3) NOT NULL,
            unit_price DECIMAL(18,2) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_sales_fulfillment_item_parent (organization_id, organization_unit_id, sales_fulfillment_id),
            KEY idx_sales_fulfillment_item_order (organization_id, organization_unit_id, sales_order_item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_invoices (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS sales_invoice_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            sales_invoice_id BIGINT UNSIGNED NOT NULL,
            sales_fulfillment_item_id BIGINT UNSIGNED NOT NULL,
            sales_order_item_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            quantity DECIMAL(18,3) NOT NULL,
            unit_price DECIMAL(18,2) NOT NULL,
            subtotal DECIMAL(18,2) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_sales_invoice_item_parent (organization_id, organization_unit_id, sales_invoice_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        foreach ([
            'sales_invoice_items',
            'sales_invoices',
            'sales_fulfillment_items',
            'sales_fulfillments',
            'sales_order_reservations',
            'sales_order_approvals',
            'sales_order_items',
            'sales_orders',
        ] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $table);
        }
    }
}
