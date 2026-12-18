<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Adds immutable cancellation actor/time metadata to stock adjustment drafts.
 */
final class AddStockAdjustmentCancellationAudit extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');
        if (!$apps->fieldExists('cancelled_by', 'stock_adjustments')) {
            $apps->query('ALTER TABLE stock_adjustments ADD COLUMN cancelled_by BIGINT UNSIGNED NULL AFTER posted_by');
        }
        if (!$apps->fieldExists('cancelled_at', 'stock_adjustments')) {
            $apps->query('ALTER TABLE stock_adjustments ADD COLUMN cancelled_at DATETIME NULL AFTER posted_at');
        }
    }

    public function down(): void
    {
        // Preserve cancellation history for operational audit.
    }
}
