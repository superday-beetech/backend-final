<?php

declare(strict_types=1);

namespace App\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Allows multiple delivery documents to reference one Sales Fulfillment.
 * Quantity limits are enforced transactionally by SalesFulfillmentDeliveryService.
 */
final class AllowMultipleSalesFulfillmentDeliveries extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE deliveries
            DROP INDEX uq_delivery_sales_fulfillment,
            ADD KEY idx_delivery_sales_fulfillment_tenant (organization_id, organization_unit_id, sales_fulfillment_id)");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $duplicates = $apps->query("SELECT organization_id, organization_unit_id, sales_fulfillment_id
            FROM deliveries
            WHERE sales_fulfillment_id IS NOT NULL
            GROUP BY organization_id, organization_unit_id, sales_fulfillment_id
            HAVING COUNT(*) > 1")->getResultArray();

        if ($duplicates !== []) {
            throw new \\RuntimeException('Tidak dapat mengembalikan unique delivery per fulfillment karena sudah ada pengiriman lebih dari satu.');
        }

        $apps->query("ALTER TABLE deliveries
            DROP INDEX idx_delivery_sales_fulfillment_tenant,
            ADD UNIQUE KEY uq_delivery_sales_fulfillment (organization_id, organization_unit_id, sales_fulfillment_id)");
    }
}
