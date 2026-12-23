<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentIdempotencyKey extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $columns = $apps->query('SHOW COLUMNS FROM supplier_payments')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Field'], $columns), true);
        if (!isset($names['idempotency_key'])) {
            $apps->query('ALTER TABLE supplier_payments ADD COLUMN idempotency_key CHAR(36) NULL AFTER payment_number');
        }

        $indexes = $apps->query('SHOW INDEX FROM supplier_payments')->getResultArray();
        $indexNames = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (!isset($indexNames['uq_supplier_payment_idempotency'])) {
            $apps->query('ALTER TABLE supplier_payments
                ADD UNIQUE KEY uq_supplier_payment_idempotency
                (organization_id, organization_unit_id, idempotency_key)');
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $indexes = $apps->query('SHOW INDEX FROM supplier_payments')->getResultArray();
        $indexNames = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (isset($indexNames['uq_supplier_payment_idempotency'])) {
            $apps->query('ALTER TABLE supplier_payments DROP INDEX uq_supplier_payment_idempotency');
        }
        if ($apps->fieldExists('idempotency_key', 'supplier_payments')) {
            $apps->query('ALTER TABLE supplier_payments DROP COLUMN idempotency_key');
        }
    }
}
