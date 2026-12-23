<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/** Tracks which posted supplier invoices receive each posted purchase-return credit. */
final class CreatePurchaseReturnInvoiceCredits extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query("CREATE TABLE IF NOT EXISTS purchase_return_invoice_allocations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_return_item_id BIGINT UNSIGNED NOT NULL,
            goods_receipt_item_id BIGINT UNSIGNED NOT NULL,
            purchase_invoice_id BIGINT UNSIGNED NOT NULL,
            quantity_base_allocated DECIMAL(18,3) NOT NULL,
            credit_amount DECIMAL(18,2) NOT NULL,
            organization_id BIGINT UNSIGNED NOT NULL,
            organization_unit_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_purchase_return_invoice_line (purchase_return_item_id, purchase_invoice_id),
            KEY idx_purchase_return_credit_invoice (purchase_invoice_id, organization_id, organization_unit_id),
            KEY idx_purchase_return_credit_receipt (goods_receipt_item_id, organization_id, organization_unit_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        Database::connect('apps')->query("DROP TABLE IF EXISTS purchase_return_invoice_allocations");
    }
}
