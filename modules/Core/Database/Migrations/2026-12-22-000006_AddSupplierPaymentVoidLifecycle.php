<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentVoidLifecycle extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payments
            ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'posted' AFTER amount,
            ADD COLUMN void_reason VARCHAR(500) NULL AFTER status,
            ADD COLUMN voided_by BIGINT UNSIGNED NULL AFTER void_reason,
            ADD COLUMN voided_at DATETIME NULL AFTER voided_by");
    }

    public function down(): void
    {
        Database::connect('apps')->query("ALTER TABLE supplier_payments
            DROP COLUMN voided_at,
            DROP COLUMN voided_by,
            DROP COLUMN void_reason,
            DROP COLUMN status");
    }
}
