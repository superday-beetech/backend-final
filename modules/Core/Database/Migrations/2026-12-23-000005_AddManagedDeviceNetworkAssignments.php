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
        if (!$apps->tableExists('managed_devices')) {
            throw new \\RuntimeException('managed_devices must exist before network assignments are added.');
        }

        // Canonical dumps may contain a subset of these fields. Add each
        // independently so one pre-existing column cannot block the others.
        $columns = $apps->query('SHOW COLUMNS FROM managed_devices')->getResultArray();
        $existingColumns = array_fill_keys(array_map(
            static fn (array $column): string => (string) $column['Field'],
            $columns
        ), true);
        $columnDefinitions = [
            'current_ip' => 'VARCHAR(45) DEFAULT NULL AFTER network',
            'assigned_ip' => 'VARCHAR(45) DEFAULT NULL AFTER current_ip',
            'ip_last_seen_at' => 'DATETIME DEFAULT NULL AFTER assigned_ip',
        ];
        foreach ($columnDefinitions as $column => $definition) {
            if (!isset($existingColumns[$column])) {
                $apps->query('ALTER TABLE managed_devices ADD COLUMN ' . $column . ' ' . $definition);
            }
        }

        $indexes = $apps->query('SHOW INDEX FROM managed_devices')->getResultArray();
        $indexNames = [];
        foreach ($indexes as $index) {
            $indexNames[(string) $index['Key_name']] = true;
        }
        if (!isset($indexNames['uq_managed_device_assigned_ip'])) {
            $apps->query('ALTER TABLE managed_devices
                ADD UNIQUE KEY uq_managed_device_assigned_ip (organization_id, unit_id, assigned_ip)');
        }
        if (!isset($indexNames['idx_managed_device_current_ip'])) {
            $apps->query('ALTER TABLE managed_devices
                ADD KEY idx_managed_device_current_ip (organization_id, unit_id, current_ip)');
        }

        foreach (array_keys($columnDefinitions) as $column) {
            $verified = $apps->query('SHOW COLUMNS FROM managed_devices LIKE ?', [$column])->getRowArray();
            if (!$verified) {
                throw new \\RuntimeException('Failed to add managed_devices.' . $column . '.');
            }
        }
    }

    public function down(): void
    {
        // Keep operational network assignments and history when rolling back.
    }
}
