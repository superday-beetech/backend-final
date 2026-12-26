<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSalesFulfillmentDistributionBridge extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE deliveries
            MODIFY distribution_order_id BIGINT UNSIGNED NULL,
            ADD COLUMN sales_fulfillment_id BIGINT UNSIGNED NULL AFTER distribution_order_id,
            ADD COLUMN carrier_name VARCHAR(120) NULL AFTER recipient_phone,
            ADD COLUMN tracking_number VARCHAR(120) NULL AFTER carrier_name,
            ADD COLUMN shipped_at DATETIME NULL AFTER tracking_number,
            ADD COLUMN delivered_at DATETIME NULL AFTER shipped_at,
            ADD COLUMN received_by VARCHAR(150) NULL AFTER delivered_at,
            ADD COLUMN proof_of_delivery TEXT NULL AFTER received_by,
            ADD UNIQUE KEY uq_delivery_sales_fulfillment (organization_id, organization_unit_id, sales_fulfillment_id),
            ADD KEY idx_delivery_fulfillment (sales_fulfillment_id)");

        $this->db->query("ALTER TABLE delivery_items
            MODIFY distribution_item_id BIGINT UNSIGNED NULL,
            ADD COLUMN sales_fulfillment_item_id BIGINT UNSIGNED NULL AFTER distribution_item_id,
            ADD KEY idx_delivery_sales_fulfillment_item (sales_fulfillment_item_id)");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $this->db->query("ALTER TABLE delivery_items
            DROP INDEX idx_delivery_sales_fulfillment_item,
            DROP COLUMN sales_fulfillment_item_id,
            MODIFY distribution_item_id BIGINT UNSIGNED NOT NULL");
        $this->db->query("ALTER TABLE deliveries
            DROP INDEX uq_delivery_sales_fulfillment,
            DROP INDEX idx_delivery_fulfillment,
            DROP COLUMN proof_of_delivery,
            DROP COLUMN received_by,
            DROP COLUMN delivered_at,
            DROP COLUMN shipped_at,
            DROP COLUMN tracking_number,
            DROP COLUMN carrier_name,
            DROP COLUMN sales_fulfillment_id,
            MODIFY distribution_order_id BIGINT UNSIGNED NOT NULL");
    }
}
