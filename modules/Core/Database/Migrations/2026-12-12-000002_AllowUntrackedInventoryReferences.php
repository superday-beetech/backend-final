<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Non-lot inventory rows have no product_batches identity. External movement
 * and transfer references therefore use NULL batch_id; internal balance and
 * valuation ledgers continue to use their neutral batch key.
 */
final class AllowUntrackedInventoryReferences extends Migration
{
    private const TABLES = [
        'stock_movements',
        'inventory_transfer_items',
    ];

    public function up(): void
    {
        $apps = Database::connect('apps');

        foreach (self::TABLES as $table) {
            if (!$this->tableExists($apps, $table)) {
                continue;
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
                continue;
            }

            $type = strtoupper(trim((string) $column['COLUMN_TYPE']));
            if (!preg_match('/^[A-Z0-9(), ]+$/', $type)) {
                throw new RuntimeException('Unsupported batch_id type on ' . $table . '.');
            }

            if ($column['IS_NULLABLE'] !== 'YES') {
                $apps->query(
                    'ALTER TABLE ' . $table . ' MODIFY COLUMN batch_id '
                    . $type . ' NULL DEFAULT NULL'
                );
            }

            $apps->query(
                'UPDATE ' . $table . ' SET batch_id = NULL WHERE batch_id = 0'
            );
        }
    }

    public function down(): void
    {
        // Non-destructive: NULL batch references represent valid non-lot stock.
    }

    private function tableExists($db, string $table): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) === 1;
    }
}
