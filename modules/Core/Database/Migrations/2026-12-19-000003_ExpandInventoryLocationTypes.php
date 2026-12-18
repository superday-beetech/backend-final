<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Expand generic location types to support warehouse zones, aisles and bins.
 */
final class ExpandInventoryLocationTypes extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("
            ALTER TABLE inventory_locations
            MODIFY COLUMN location_type
            ENUM('warehouse','zone','aisle','rack','bin','store','transit','other')
            NOT NULL DEFAULT 'warehouse'
        ");
    }

    public function down(): void
    {
        // Keep expanded types; narrowing an operational location enum could lose layout data.
    }
}
