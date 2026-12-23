<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSupplierPaymentVoidLifecycle extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $columns = $apps->query('SHOW COLUMNS FROM supplier_payments')->getResultArray();
        $names = array_fill_keys(array_map(static fn (array $row): string => (string) $row['Field'], $columns), true);
        $definitions = [
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'posted' AFTER amount",
            'void_reason' => 'VARCHAR(500) NULL AFTER status',
            'voided_by' => 'BIGINT UNSIGNED NULL AFTER void_reason',
            'voided_at' => 'DATETIME NULL AFTER voided_by',
        ];
        foreach ($definitions as $column => $definition) {
            if (!isset($names[$column])) {
                $apps->query('ALTER TABLE supplier_payments ADD COLUMN ' . $column . ' ' . $definition);
            }
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        foreach (['voided_at', 'voided_by', 'void_reason', 'status'] as $column) {
            if ($apps->fieldExists($column, 'supplier_payments')) {
                $apps->query('ALTER TABLE supplier_payments DROP COLUMN ' . $column);
            }
        }
    }
}
