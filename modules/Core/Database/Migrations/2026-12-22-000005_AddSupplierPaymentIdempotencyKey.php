<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentIdempotencyKey extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payments
            ADD COLUMN idempotency_key CHAR(36) NULL AFTER payment_number,
            ADD UNIQUE KEY uq_supplier_payment_idempotency
                (organization_id, organization_unit_id, idempotency_key)");
    }

    public function down(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payments
            DROP INDEX uq_supplier_payment_idempotency,
            DROP COLUMN idempotency_key");
    }
}
