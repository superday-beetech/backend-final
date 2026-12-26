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
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $this->db->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');

        $this->db->query("ALTER TABLE customer_payments
            ADD COLUMN sales_invoice_id BIGINT UNSIGNED NULL AFTER sale_id,
            ADD COLUMN idempotency_key VARCHAR(64) NULL AFTER cashier_shift_id,
            ADD UNIQUE KEY uq_customer_payment_idempotency (organization_id, organization_unit_id, idempotency_key),
            ADD KEY idx_customer_payment_sales_invoice (organization_id, organization_unit_id, sales_invoice_id)");

        $this->db->query("ALTER TABLE customer_payment_allocations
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

        $this->db->query("CREATE TRIGGER trg_cpa_validate_before_insert
            BEFORE INSERT ON customer_payment_allocations
            FOR EACH ROW
            BEGIN
                IF (
                    (NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL AND NEW.sales_invoice_id IS NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)
                    OR (NEW.distribution_order_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                END IF;
                IF NEW.allocated_amount <= 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                END IF;
            END");

        $this->db->query("CREATE TRIGGER trg_cpa_validate_before_update
            BEFORE UPDATE ON customer_payment_allocations
            FOR EACH ROW
            BEGIN
                IF (
                    (NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL AND NEW.sales_invoice_id IS NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)
                    OR (NEW.distribution_order_id IS NOT NULL AND NEW.sales_invoice_id IS NOT NULL)
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                END IF;
                IF NEW.allocated_amount <= 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                END IF;
            END");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $this->db->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $this->db->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');
        $this->db->query("ALTER TABLE customer_payment_allocations
            DROP INDEX idx_customer_payment_allocation_invoice,
            DROP COLUMN sales_invoice_id,
            MODIFY COLUMN target_type VARCHAR(20) GENERATED ALWAYS AS (
                CASE WHEN sale_id IS NOT NULL THEN 'sale'
                     WHEN distribution_order_id IS NOT NULL THEN 'distribution'
                END
            ) STORED,
            MODIFY COLUMN target_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(sale_id, distribution_order_id)) STORED");
        $this->db->query("ALTER TABLE customer_payments
            DROP INDEX uq_customer_payment_idempotency,
            DROP INDEX idx_customer_payment_sales_invoice,
            DROP COLUMN idempotency_key,
            DROP COLUMN sales_invoice_id");
        $this->db->query("CREATE TRIGGER trg_cpa_validate_before_insert
            BEFORE INSERT ON customer_payment_allocations
            FOR EACH ROW
            BEGIN
                IF ((NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                END IF;
                IF NEW.allocated_amount <= 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                END IF;
            END");
        $this->db->query("CREATE TRIGGER trg_cpa_validate_before_update
            BEFORE UPDATE ON customer_payment_allocations
            FOR EACH ROW
            BEGIN
                IF ((NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL)
                    OR (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                END IF;
                IF NEW.allocated_amount <= 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                END IF;
            END");
    }
}
