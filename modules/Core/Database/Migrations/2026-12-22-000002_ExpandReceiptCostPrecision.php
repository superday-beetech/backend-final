<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Preserve prorated PO discounts in receipt and supplier-return unit costs.
 * Both values feed inventory layers, batches and GRNI/return accounting.
 */
final class ExpandReceiptCostPrecision extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE goods_receipt_items
            MODIFY unit_cost DECIMAL(18,6) NOT NULL DEFAULT 0.000000");
        $apps->query("ALTER TABLE purchase_return_items
            MODIFY unit_cost DECIMAL(18,6) NOT NULL DEFAULT 0.000000");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query("ALTER TABLE goods_receipt_items
            MODIFY unit_cost DECIMAL(16,2) NOT NULL DEFAULT 0.00");
        $apps->query("ALTER TABLE purchase_return_items
            MODIFY unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00");
    }
}
