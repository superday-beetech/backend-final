<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;
use RuntimeException;

/**
 * Allow stock opname lines to represent products without lot tracking.
 * A NULL batch_id is the persisted identity for non-lot stock.
 */
final class AllowUntrackedStockOpnameItems extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $table = 'stock_opname_items';

        $tableExists = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        )->getRowArray();

        if ((int) ($tableExists['total'] ?? 0) !== 1) {
            return;
        }

        $column = $apps->query(
            'SELECT COLUMN_TYPE, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [$table, 'batch_id']
        )->getRowArray();

        if ($column === null) {
            return;
        }

        $type = strtoupper(trim((string) $column['COLUMN_TYPE']));
        if (!preg_match('/^[A-Z0-9(), ]+$/', $type)) {
            throw new RuntimeException('Unsupported batch_id type on stock_opname_items.');
        }

        if ($column['IS_NULLABLE'] !== 'YES') {
            $apps->query(
                'ALTER TABLE stock_opname_items MODIFY COLUMN batch_id '
                . $type . ' NULL DEFAULT NULL'
            );
        }

        $apps->query(
            'UPDATE stock_opname_items SET batch_id = NULL WHERE batch_id = 0'
        );
    }

    public function down(): void
    {
        // Deliberately non-destructive: NULL is a valid non-lot stock identity.
    }
}
