<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddManagedDeviceToken extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        if ($apps->tableExists('managed_devices') && !$apps->fieldExists('device_token_hash', 'managed_devices')) {
            $apps->query("ALTER TABLE managed_devices ADD COLUMN device_token_hash CHAR(64) NOT NULL DEFAULT '' AFTER device_key_hash");
        }
    }

    public function down(): void
    {
        // Retain the authorization hash; removing it would make existing POS terminals fail closed.
    }
}
