<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Makes the destination organization unit explicit on inventory transfers.
 * Existing transfer destinations are backfilled from their actual location.
 */
final class AddInventoryTransferDestinationUnit extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        if (!$this->tableExists($apps, 'inventory_transfers')) {
            return;
        }
        if (!$this->tableExists($apps, 'inventory_locations')) {
            throw new RuntimeException('Inventory transfer migration requires inventory_locations.');
        }

        if (!$this->indexExists($apps, 'inventory_locations', 'uq_inventory_location_tenant_identity')) {
            $apps->query(
                'ALTER TABLE inventory_locations
                 ADD UNIQUE INDEX uq_inventory_location_tenant_identity
                 (id, organization_id, organization_unit_id)'
            );
        }

        $this->addColumnIfMissing($apps, 'to_organization_unit_id', 'BIGINT UNSIGNED NULL AFTER to_location_id');
        $this->addColumnIfMissing($apps, 'received_by', 'BIGINT UNSIGNED NULL');
        $this->addColumnIfMissing($apps, 'received_at', 'DATETIME NULL');

        $apps->query(
            'UPDATE inventory_transfers t
             INNER JOIN inventory_locations l
               ON l.id = t.to_location_id
              AND l.organization_id = t.organization_id
             SET t.to_organization_unit_id = l.organization_unit_id
             WHERE t.to_organization_unit_id IS NULL'
        );

        $invalid = $apps->query(
            'SELECT COUNT(*) AS total
             FROM inventory_transfers
             WHERE to_organization_unit_id IS NULL'
        )->getRowArray();

        if ((int) ($invalid['total'] ?? 0) > 0) {
            throw new RuntimeException(
                'Some inventory transfers have no valid destination unit. Resolve their destination locations before migrating.'
            );
        }

        $apps->query(
            "ALTER TABLE inventory_transfers
             MODIFY to_organization_unit_id BIGINT UNSIGNED NOT NULL,
             MODIFY status ENUM('draft','posted','in_transit','received','cancelled')
                 NOT NULL DEFAULT 'draft'"
        );

        if (!$this->foreignKeyExists($apps, 'inventory_transfers', 'fk_inventory_transfer_to_tenant')) {
            if ($this->indexExists($apps, 'inventory_transfers', 'fk_inventory_transfer_to_tenant')) {
                $apps->query('ALTER TABLE inventory_transfers DROP INDEX fk_inventory_transfer_to_tenant');
            }

            $apps->query(
                'ALTER TABLE inventory_transfers
                 ADD CONSTRAINT fk_inventory_transfer_to_tenant
                 FOREIGN KEY (to_location_id, organization_id, to_organization_unit_id)
                 REFERENCES inventory_locations (id, organization_id, organization_unit_id)'
            );
        }
    }

    public function down(): void
    {
        // Non-destructive: transfer destination and receipt history must survive rollback.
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

    private function addColumnIfMissing($db, string $column, string $definition): void
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            ['inventory_transfers', $column]
        )->getRowArray();

        if ((int) ($row['total'] ?? 0) === 0) {
            $db->query('ALTER TABLE inventory_transfers ADD COLUMN ' . $column . ' ' . $definition);
        }
    }

    private function indexExists($db, string $table, string $index): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    private function foreignKeyExists($db, string $table, string $constraint): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $constraint]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }
}
