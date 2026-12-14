<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Corrects the cash transfer default state for both fresh and upgraded databases.
 * A transfer must be created as draft and can only become posted with its journal.
 */
final class CorrectCashTransferDraftDefault extends Migration
{
    public function up(): void
    {
        Database::connect('apps')->query(
            "ALTER TABLE cash_transfers ALTER COLUMN status SET DEFAULT 'draft'"
        );
    }

    public function down(): void
    {
        // Intentionally forward-only: rollback must never restore an unsafe 'posted' default.
    }
}
