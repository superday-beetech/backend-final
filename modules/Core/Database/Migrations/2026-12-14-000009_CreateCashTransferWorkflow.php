<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Adds a tenant-scoped cash/bank transfer source document.
 * The source document, cash movements, and GL journal are posted atomically.
 */
final class CreateCashTransferWorkflow extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query(
            "CREATE TABLE IF NOT EXISTS cash_transfers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                transfer_number VARCHAR(50) NOT NULL,
                transfer_date DATE NOT NULL,
                from_payment_method VARCHAR(30) NOT NULL,
                to_payment_method VARCHAR(30) NOT NULL,
                amount DECIMAL(18,2) NOT NULL,
                fee_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                fee_payment_method VARCHAR(30) NULL,
                reference_number VARCHAR(100) NULL,
                notes VARCHAR(500) NULL,
                status VARCHAR(12) NOT NULL DEFAULT 'posted',
                posted_at DATETIME NOT NULL,
                posted_by BIGINT UNSIGNED NOT NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_cash_transfer_number (organization_id, organization_unit_id, transfer_number),
                KEY idx_cash_transfer_date (organization_id, organization_unit_id, transfer_date, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_delete');
        $apps->query("
            CREATE TRIGGER trg_cash_transfers_guard_update
            BEFORE UPDATE ON cash_transfers
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted cash transfers are immutable';
                END IF;
            END
        ");
        $apps->query("
            CREATE TRIGGER trg_cash_transfers_guard_delete
            BEFORE DELETE ON cash_transfers
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted cash transfers cannot be deleted';
                END IF;
            END
        ");

        $now = date('Y-m-d H:i:s');
        $apps->query(
            'INSERT IGNORE INTO document_number_types
                (document_type, prefix, is_active, created_at, updated_at)
             VALUES (?, ?, 1, ?, ?)',
            ['cash_transfer', 'CT', $now, $now]
        );
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_update');

        // Cash transfer records and numbering history are financial evidence.
        // Keep the table and document-number configuration on rollback.
    }
}
