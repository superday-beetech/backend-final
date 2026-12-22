<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Allows fractional purchase units (e.g. 10 base units / 12 per pack)
 * while keeping generated base quantity at the existing 3-decimal precision.
 */
final class ExpandPurchaseInvoiceQuantityPrecision extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query("ALTER TABLE purchase_invoice_items
            MODIFY quantity DECIMAL(16,6) NOT NULL");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $fractionalRows = (int) $apps->query(
            "SELECT COUNT(*) AS total FROM purchase_invoice_items
             WHERE quantity <> ROUND(quantity, 3)"
        )->getRowArray()['total'];

        if ($fractionalRows > 0) {
            throw new \RuntimeException(
                'Tidak dapat rollback: terdapat kuantitas invoice dengan presisi lebih dari 3 desimal.'
            );
        }

        $apps->query("ALTER TABLE purchase_invoice_items
            MODIFY quantity DECIMAL(16,3) NOT NULL");
    }
}
