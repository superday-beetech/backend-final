<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class CreatePrinterDeviceConfigurations extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query(
            "CREATE TABLE IF NOT EXISTS printer_device_configurations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                unit_id BIGINT UNSIGNED NOT NULL,
                device_key VARCHAR(64) NOT NULL,
                device_name VARCHAR(120) NOT NULL,
                device_type VARCHAR(24) NOT NULL DEFAULT 'cashier',
                configuration JSON NOT NULL,
                config_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_by BIGINT UNSIGNED DEFAULT NULL,
                updated_by BIGINT UNSIGNED DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_printer_device_scope (organization_id, unit_id, device_key),
                KEY idx_printer_device_unit (organization_id, unit_id),
                KEY idx_printer_device_type (organization_id, unit_id, device_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function down(): void
    {
        // Retain operational printer configuration on rollback.
    }
}
