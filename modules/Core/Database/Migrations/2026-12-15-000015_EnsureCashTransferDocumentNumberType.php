<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Repairs cash-transfer numbering on databases where the original CT prefix
 * collided with the existing cash_transaction prefix and INSERT IGNORE
 * silently skipped registration.
 */
final class EnsureCashTransferDocumentNumberType extends Migration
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
            ['cash_transfer', 'CFT', $now, $now]
        );
    }

    public function down(): void
    {
        // Keep the registered type and allocated numbering history on rollback.
    }
}
