<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use Config\\Database;

/**
 * Corrects the cash-transfer document prefix on databases where migration 000009
 * was already applied with the legacy CFT value.
 */
final class CorrectCashTransferDocumentPrefix extends Migration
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
                is_active = VALUES(is_active),
                updated_at = VALUES(updated_at)',
            ['cash_transfer', 'CT', $now, $now]
        );
    }

    public function down(): void
    {
        // Intentionally forward-only; restoring the legacy CFT prefix is unsafe.
    }
}
