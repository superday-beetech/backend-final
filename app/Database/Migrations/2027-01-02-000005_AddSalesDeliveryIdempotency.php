<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSalesDeliveryIdempotency extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE deliveries
            ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER sales_fulfillment_id,
            ADD COLUMN request_hash CHAR(64) NULL AFTER idempotency_key,
            ADD UNIQUE KEY uq_delivery_tenant_idempotency (organization_id, organization_unit_id, idempotency_key)");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE deliveries
            DROP INDEX uq_delivery_tenant_idempotency,
            DROP COLUMN request_hash,
            DROP COLUMN idempotency_key");
    }
}
