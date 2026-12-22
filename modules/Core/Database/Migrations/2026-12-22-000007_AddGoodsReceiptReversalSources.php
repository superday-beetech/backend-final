<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddGoodsReceiptReversalSources extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE inventory_layers
            ADD COLUMN source_type VARCHAR(40) NULL AFTER expired_at,
            ADD COLUMN source_id BIGINT UNSIGNED NULL AFTER source_type,
            ADD COLUMN source_quantity DECIMAL(18,3) NULL AFTER source_id,
            ADD KEY idx_inventory_layer_source (organization_id, organization_unit_id, source_type, source_id)");
        $apps->query("ALTER TABLE goods_receipts
            ADD COLUMN void_reason VARCHAR(500) NULL AFTER status,
            ADD COLUMN voided_by BIGINT UNSIGNED NULL AFTER void_reason,
            ADD COLUMN voided_at DATETIME NULL AFTER voided_by");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE goods_receipts
            DROP COLUMN voided_at,
            DROP COLUMN voided_by,
            DROP COLUMN void_reason");
        $apps->query("ALTER TABLE inventory_layers
            DROP INDEX idx_inventory_layer_source,
            DROP COLUMN source_quantity,
            DROP COLUMN source_id,
            DROP COLUMN source_type");
    }
}
