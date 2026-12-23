<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentAllocationVoidAudit extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $rows = $apps->query('SHOW COLUMNS FROM supplier_payment_allocations')->getResultArray();
        $existing = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Field'], $rows), true);
        $definitions = [
            'voided_at' => 'DATETIME NULL AFTER updated_at',
            'voided_by' => 'BIGINT UNSIGNED NULL AFTER voided_at',
            'void_reason' => 'VARCHAR(500) NULL AFTER voided_by',
        ];
        foreach ($definitions as $column => $definition) {
            if (!isset($existing[$column])) {
                $apps->query('ALTER TABLE supplier_payment_allocations ADD COLUMN ' . $column . ' ' . $definition);
            }
        }

        $indexes = $apps->query('SHOW INDEX FROM supplier_payment_allocations')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (!isset($names['idx_supplier_payment_allocations_active'])) {
            $apps->query('ALTER TABLE supplier_payment_allocations
                ADD KEY idx_supplier_payment_allocations_active
                (purchase_invoice_id, organization_id, organization_unit_id, voided_at)');
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $indexes = $apps->query('SHOW INDEX FROM supplier_payment_allocations')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Key_name'], $indexes), true);
        if (isset($names['idx_supplier_payment_allocations_active'])) {
            $apps->query('ALTER TABLE supplier_payment_allocations DROP INDEX idx_supplier_payment_allocations_active');
        }
        foreach (['void_reason', 'voided_by', 'voided_at'] as $column) {
            if ($apps->fieldExists($column, 'supplier_payment_allocations')) {
                $apps->query('ALTER TABLE supplier_payment_allocations DROP COLUMN ' . $column);
            }
        }
    }
}
