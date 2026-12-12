<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Ensure the server-side Purchase Order document number type is registered.
 * Uses the business database because document_number_types/counters live in cakra_apps.
 */
final class EnsurePurchaseOrderDocumentNumberType extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        $now = date('Y-m-d H:i:s');

        $apps->query(
            'INSERT INTO document_number_types
                (document_type, prefix, is_active, created_at, updated_at)
             VALUES (?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE
                prefix = VALUES(prefix),
                is_active = 1,
                updated_at = VALUES(updated_at)',
            ['purchase_order', 'PO', $now, $now]
        );
    }

    public function down(): void
    {
        // Intentionally retain the document type and counters to preserve numbering history.
    }
}
