<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Tracks the part of a posted purchase return that reverses GRNI rather than
 * a posted supplier invoice. Existing posted returns are backfilled from their
 * existing purchase_return_invoice_allocations.
 */
final class TrackUninvoicedPurchaseReturnQuantity extends Migration
{
    public function up(): void
    {
        $db = Database::connect('apps');
        $db->query("ALTER TABLE purchase_return_items
            ADD COLUMN uninvoiced_quantity_base DECIMAL(18,3) NULL AFTER quantity");

        $db->query("UPDATE purchase_return_items pri
            INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
            LEFT JOIN (
                SELECT purchase_return_item_id,
                       SUM(quantity_base_allocated) AS allocated_quantity
                  FROM purchase_return_invoice_allocations
                 GROUP BY purchase_return_item_id
            ) credits ON credits.purchase_return_item_id = pri.id
            SET pri.uninvoiced_quantity_base = GREATEST(
                pri.quantity - COALESCE(credits.allocated_quantity, 0),
                0
            )
            WHERE pr.status = 'posted'");
    }

    public function down(): void
    {
        Database::connect('apps')->query(
            'ALTER TABLE purchase_return_items DROP COLUMN uninvoiced_quantity_base'
        );
    }
}
