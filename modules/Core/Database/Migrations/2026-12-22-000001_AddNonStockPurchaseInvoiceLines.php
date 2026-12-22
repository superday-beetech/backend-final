<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Adds an explicitly non-stock purchase invoice mode.
 *
 * Expense lines have no product/unit identity and must post to an active
 * expense account. Inventory invoice rows retain their existing defaults.
 */
final class AddNonStockPurchaseInvoiceLines extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("ALTER TABLE purchase_invoices
            MODIFY source_type ENUM('purchase_order','direct','expense')
            COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'purchase_order'");

        $apps->query("ALTER TABLE purchase_invoice_items
            MODIFY product_id BIGINT UNSIGNED NULL,
            MODIFY unit_id BIGINT UNSIGNED NULL,
            ADD COLUMN line_type VARCHAR(20) NOT NULL DEFAULT 'inventory' AFTER purchase_invoice_id,
            ADD COLUMN account_id BIGINT UNSIGNED NULL AFTER unit_id,
            ADD COLUMN description VARCHAR(500) NULL AFTER account_id,
            ADD KEY idx_purchase_invoice_items_account (account_id),
            ADD CONSTRAINT chk_purchase_invoice_item_line_type
                CHECK (line_type IN ('inventory','expense')),
            ADD CONSTRAINT chk_purchase_invoice_item_account_type
                CHECK (
                    (line_type = 'inventory' AND account_id IS NULL AND product_id IS NOT NULL AND unit_id IS NOT NULL)
                    OR (line_type = 'expense' AND account_id IS NOT NULL AND product_id IS NULL AND unit_id IS NULL)
                )");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        $expenseRows = (int) $apps->table('purchase_invoices')
            ->where('source_type', 'expense')->countAllResults();
        if ($expenseRows > 0) {
            throw new \RuntimeException('Tidak dapat rollback: masih ada invoice biaya non-persediaan.');
        }

        $apps->query("ALTER TABLE purchase_invoice_items
            DROP CHECK chk_purchase_invoice_item_account_type,
            DROP CHECK chk_purchase_invoice_item_line_type,
            DROP INDEX idx_purchase_invoice_items_account,
            DROP COLUMN description,
            DROP COLUMN account_id,
            DROP COLUMN line_type,
            MODIFY product_id BIGINT UNSIGNED NOT NULL,
            MODIFY unit_id BIGINT UNSIGNED NOT NULL");

        $apps->query("ALTER TABLE purchase_invoices
            MODIFY source_type ENUM('purchase_order','direct')
            COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'purchase_order'");
    }
}
