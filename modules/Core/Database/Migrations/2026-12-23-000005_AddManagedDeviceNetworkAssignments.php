<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

final class AddManagedDeviceNetworkAssignments extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE managed_devices
            ADD COLUMN current_ip VARCHAR(45) DEFAULT NULL AFTER network,
            ADD COLUMN assigned_ip VARCHAR(45) DEFAULT NULL AFTER current_ip,
            ADD COLUMN ip_last_seen_at DATETIME DEFAULT NULL AFTER assigned_ip,
            ADD KEY idx_managed_device_assigned_ip (organization_id, unit_id, assigned_ip),
            ADD KEY idx_managed_device_current_ip (organization_id, unit_id, current_ip)");
    }

    public function down(): void
    {
        // Keep operational network assignments and history when rolling back.
    }
}
