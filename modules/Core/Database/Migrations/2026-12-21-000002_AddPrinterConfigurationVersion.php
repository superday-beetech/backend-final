<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

final class AddPrinterConfigurationVersion extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        if ($apps->tableExists('printer_device_configurations')
            && !$apps->fieldExists('config_version', 'printer_device_configurations')) {
            $apps->query(
                'ALTER TABLE printer_device_configurations
                 ADD COLUMN config_version BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER configuration'
            );
        }
    }

    public function down(): void
    {
        // Keep version metadata; removing it would re-enable silent lost updates.
    }
}
