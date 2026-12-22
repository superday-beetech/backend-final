<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentAllocationVoidAudit extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payment_allocations
            ADD COLUMN voided_at DATETIME NULL AFTER updated_at,
            ADD COLUMN voided_by BIGINT UNSIGNED NULL AFTER voided_at,
            ADD COLUMN void_reason VARCHAR(500) NULL AFTER voided_by,
            ADD KEY idx_supplier_payment_allocations_active
                (purchase_invoice_id, organization_id, organization_unit_id, voided_at)");
    }

    public function down(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payment_allocations
            DROP INDEX idx_supplier_payment_allocations_active,
            DROP COLUMN void_reason,
            DROP COLUMN voided_by,
            DROP COLUMN voided_at");
    }
}
