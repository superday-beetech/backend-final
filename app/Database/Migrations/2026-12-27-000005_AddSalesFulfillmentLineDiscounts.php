<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddSalesFulfillmentLineDiscounts extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        if ($apps->tableExists('sales_fulfillment_items') && !$apps->fieldExists('discount_amount', 'sales_fulfillment_items')) {
            $apps->query("ALTER TABLE sales_fulfillment_items
                ADD COLUMN discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER unit_price");
        }
        if ($apps->tableExists('sales_invoice_items') && !$apps->fieldExists('discount_amount', 'sales_invoice_items')) {
            $apps->query("ALTER TABLE sales_invoice_items
                ADD COLUMN discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER unit_price");
        }
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        if ($apps->tableExists('sales_invoice_items') && $apps->fieldExists('discount_amount', 'sales_invoice_items')) {
            $apps->query("ALTER TABLE sales_invoice_items DROP COLUMN discount_amount");
        }
        if ($apps->tableExists('sales_fulfillment_items') && $apps->fieldExists('discount_amount', 'sales_fulfillment_items')) {
            $apps->query("ALTER TABLE sales_fulfillment_items DROP COLUMN discount_amount");
        }
    }
}
