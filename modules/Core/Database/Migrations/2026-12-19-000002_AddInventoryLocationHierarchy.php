<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Adds a tenant-scoped parent relationship for warehouse zones/racks/bins.
 * Existing flat locations remain valid with a NULL parent.
 */
final class AddInventoryLocationHierarchy extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        if (!$this->columnExists($apps, 'inventory_locations', 'parent_location_id')) {
            $apps->query(
                'ALTER TABLE inventory_locations
                 ADD COLUMN parent_location_id BIGINT UNSIGNED NULL AFTER location_type'
            );
        }
        if (!$this->indexExists($apps, 'inventory_locations', 'idx_inventory_locations_parent')) {
            $apps->query(
                'ALTER TABLE inventory_locations
                 ADD KEY idx_inventory_locations_parent
                 (organization_id, organization_unit_id, parent_location_id)'
            );
        }
    }

    public function down(): void
    {
        // Parent relationships are retained to avoid flattening live warehouse layouts.
    }

    private function columnExists($db, string $table, string $column): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->getRowArray();
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists($db, string $table, string $index): bool
    {
        $row = $db->query(
            'SELECT COUNT(*) AS total FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();
        return (int) ($row['total'] ?? 0) > 0;
    }
}
