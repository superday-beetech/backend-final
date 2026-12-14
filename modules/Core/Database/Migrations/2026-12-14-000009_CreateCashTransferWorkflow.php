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
                status VARCHAR(12) NOT NULL DEFAULT 'draft',
                posted_at DATETIME NULL,
                posted_by BIGINT UNSIGNED NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_cash_transfer_number (organization_id, organization_unit_id, transfer_number),
                KEY idx_cash_transfer_date (organization_id, organization_unit_id, transfer_date, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_delete');
        $apps->query("
            CREATE TRIGGER trg_cash_transfers_guard_insert
            BEFORE INSERT ON cash_transfers
            FOR EACH ROW
            BEGIN
                IF NEW.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cash transfer must be created as draft before posting';
                END IF;
            END
        ");
        $apps->query("
            CREATE TRIGGER trg_cash_transfers_guard_update
            BEFORE UPDATE ON cash_transfers
            FOR EACH ROW
            BEGIN
                DECLARE v_journal_count BIGINT DEFAULT 0;

                IF OLD.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted cash transfers are immutable';
                END IF;

                IF NEW.organization_id <> OLD.organization_id
                   OR NEW.organization_unit_id <> OLD.organization_unit_id
                   OR NEW.transfer_number <> OLD.transfer_number
                   OR NEW.transfer_date <> OLD.transfer_date
                   OR NEW.from_payment_method <> OLD.from_payment_method
                   OR NEW.to_payment_method <> OLD.to_payment_method
                   OR NEW.amount <> OLD.amount
                   OR NEW.fee_amount <> OLD.fee_amount
                   OR NOT (NEW.fee_payment_method <=> OLD.fee_payment_method)
                   OR NOT (NEW.reference_number <=> OLD.reference_number)
                   OR NOT (NEW.notes <=> OLD.notes)
                   OR NEW.created_by <> OLD.created_by
                   OR NEW.created_at <> OLD.created_at THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cash transfer details are immutable after creation';
                END IF;

                IF NEW.status <> OLD.status
                   AND NOT (OLD.status = 'draft' AND NEW.status = 'posted') THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cash transfer status transition is not allowed';
                END IF;

                IF NEW.status = 'posted'
                   AND (NEW.posted_at IS NULL OR NEW.posted_by IS NULL) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted cash transfer requires posting metadata';
                END IF;

                IF NEW.status = 'posted' THEN
                    SELECT COUNT(*)
                      INTO v_journal_count
                      FROM journal_entries
                     WHERE source_type = 'cash_transfer'
                       AND source_id = OLD.id
                       AND organization_id = OLD.organization_id
                       AND organization_unit_id = OLD.organization_unit_id
                       AND journal_code = 'cash_transfer_post'
                       AND status = 'posted';

                    IF v_journal_count <> 1 THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Cash transfer cannot be posted without its posted journal';
                    END IF;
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
        $apps = Database::connect('apps');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_cash_transfers_guard_insert');

        // Cash transfer records and numbering history are financial evidence.
        // Keep the table and document-number configuration on rollback.
    }
}
