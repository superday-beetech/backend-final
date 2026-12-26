<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddSalesInvoiceCustomerPaymentAllocation extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE customer_payments
            ADD COLUMN sales_invoice_id BIGINT UNSIGNED NULL AFTER sale_id,
            ADD COLUMN idempotency_key VARCHAR(64) NULL AFTER cashier_shift_id,
            ADD UNIQUE KEY uq_customer_payment_idempotency (organization_id, organization_unit_id, idempotency_key),
            ADD KEY idx_customer_payment_sales_invoice (organization_id, organization_unit_id, sales_invoice_id)");

        $this->db->query("ALTER TABLE customer_payment_allocations
            ADD COLUMN sales_invoice_id BIGINT UNSIGNED NULL AFTER sale_id,
            ADD KEY idx_customer_payment_allocation_invoice (organization_id, organization_unit_id, sales_invoice_id)");
    }

    public function down(): void
    {
        $this->db->query("ALTER TABLE customer_payment_allocations
            DROP INDEX idx_customer_payment_allocation_invoice,
            DROP COLUMN sales_invoice_id");
        $this->db->query("ALTER TABLE customer_payments
            DROP INDEX uq_customer_payment_idempotency,
            DROP INDEX idx_customer_payment_sales_invoice,
            DROP COLUMN idempotency_key,
            DROP COLUMN sales_invoice_id");
    }
}
