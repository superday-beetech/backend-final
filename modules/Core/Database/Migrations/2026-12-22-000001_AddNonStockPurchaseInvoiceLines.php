<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Adds an explicitly non-stock purchase invoice mode.
 *
 * Safe for both legacy schemas and canonical dumps that already contain
 * some or all of the expense-line columns.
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
            MODIFY unit_id BIGINT UNSIGNED NULL");

        if (!$apps->fieldExists('line_type', 'purchase_invoice_items')) {
            $apps->query("ALTER TABLE purchase_invoice_items
                ADD COLUMN line_type VARCHAR(20) NOT NULL DEFAULT 'inventory' AFTER purchase_invoice_id");
        }
        if (!$apps->fieldExists('account_id', 'purchase_invoice_items')) {
            $apps->query("ALTER TABLE purchase_invoice_items
                ADD COLUMN account_id BIGINT UNSIGNED NULL AFTER unit_id");
        }
        if (!$apps->fieldExists('description', 'purchase_invoice_items')) {
            $apps->query("ALTER TABLE purchase_invoice_items
                ADD COLUMN description VARCHAR(500) NULL AFTER account_id");
        }

        $index = $apps->query(
            "SHOW INDEX FROM purchase_invoice_items WHERE Key_name = ?",
            ['idx_purchase_invoice_items_account']
        )->getResultArray();
        if ($index === []) {
            $apps->query("ALTER TABLE purchase_invoice_items
                ADD KEY idx_purchase_invoice_items_account (account_id)");
        }

        $createTable = $apps->query('SHOW CREATE TABLE purchase_invoice_items')->getRowArray();
        $createSql = (string) ($createTable['Create Table'] ?? '');
        if (!str_contains($createSql, 'chk_purchase_invoice_item_line_type')) {
            $apps->query("ALTER TABLE purchase_invoice_items
                ADD CONSTRAINT chk_purchase_invoice_item_line_type
                CHECK (line_type IN ('inventory','expense'))");
        }

        // Recreate guards deterministically so repeated migrations repair drift.
        $apps->query("DROP TRIGGER IF EXISTS trg_purchase_invoice_item_guard_insert");
        $apps->query("DROP TRIGGER IF EXISTS trg_purchase_invoice_item_guard_update");
        $apps->query("CREATE TRIGGER trg_purchase_invoice_item_guard_insert
            BEFORE INSERT ON purchase_invoice_items
            FOR EACH ROW
            BEGIN
                IF NEW.line_type = 'expense' AND
                   (NEW.account_id IS NULL OR TRIM(COALESCE(NEW.description, '')) = ''
                    OR NEW.product_id IS NOT NULL OR NEW.unit_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid expense invoice line identity';
                ELSEIF NEW.line_type = 'inventory' AND
                   (NEW.product_id IS NULL OR NEW.unit_id IS NULL OR NEW.account_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid inventory invoice line identity';
                END IF;
            END");
        $apps->query("CREATE TRIGGER trg_purchase_invoice_item_guard_update
            BEFORE UPDATE ON purchase_invoice_items
            FOR EACH ROW
            BEGIN
                IF NEW.line_type = 'expense' AND
                   (NEW.account_id IS NULL OR TRIM(COALESCE(NEW.description, '')) = ''
                    OR NEW.product_id IS NOT NULL OR NEW.unit_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid expense invoice line identity';
                ELSEIF NEW.line_type = 'inventory' AND
                   (NEW.product_id IS NULL OR NEW.unit_id IS NULL OR NEW.account_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid inventory invoice line identity';
                END IF;
            END");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        $expenseRows = (int) $apps->table('purchase_invoices')
            ->where('source_type', 'expense')->countAllResults();
        if ($expenseRows > 0) {
            throw new \\RuntimeException('Tidak dapat rollback: masih ada invoice biaya non-persediaan.');
        }

        $apps->query("DROP TRIGGER IF EXISTS trg_purchase_invoice_item_guard_insert");
        $apps->query("DROP TRIGGER IF EXISTS trg_purchase_invoice_item_guard_update");

        $createTable = $apps->query('SHOW CREATE TABLE purchase_invoice_items')->getRowArray();
        if (str_contains((string) ($createTable['Create Table'] ?? ''), 'chk_purchase_invoice_item_line_type')) {
            $apps->query("ALTER TABLE purchase_invoice_items DROP CHECK chk_purchase_invoice_item_line_type");
        }
        $apps->query("ALTER TABLE purchase_invoice_items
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
