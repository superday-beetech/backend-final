<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Protect posted accounting journals as immutable financial evidence.
 *
 * Journals are assembled in draft state, populated with all lines, and then
 * atomically transitioned to posted by AccountingService.
 */
final class AddAccountingJournalImmutabilityGuards extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_no_posted_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_no_posted_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_delete');

        $apps->query("
            CREATE TRIGGER trg_journal_entries_no_posted_insert
            BEFORE INSERT ON journal_entries
            FOR EACH ROW
            BEGIN
                IF NEW.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Journal must be created as draft before posting';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_journal_entries_guard_update
            BEFORE UPDATE ON journal_entries
            FOR EACH ROW
            BEGIN
                DECLARE v_line_count BIGINT DEFAULT 0;
                DECLARE v_line_debit DECIMAL(18,2) DEFAULT 0.00;
                DECLARE v_line_credit DECIMAL(18,2) DEFAULT 0.00;
                DECLARE v_invalid_line_count BIGINT DEFAULT 0;
                DECLARE v_invalid_account_count BIGINT DEFAULT 0;

                IF OLD.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted journal entries are immutable';
                END IF;

                IF NEW.status = 'posted' THEN
                    SELECT COUNT(*), COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0)
                      INTO v_line_count, v_line_debit, v_line_credit
                      FROM journal_lines
                     WHERE journal_entry_id = OLD.id
                       AND organization_id = OLD.organization_id
                       AND organization_unit_id = OLD.organization_unit_id;

                    SELECT COUNT(*)
                      INTO v_invalid_line_count
                      FROM journal_lines
                     WHERE journal_entry_id = OLD.id
                       AND organization_id = OLD.organization_id
                       AND organization_unit_id = OLD.organization_unit_id
                       AND (
                            debit < 0
                            OR credit < 0
                            OR (debit > 0 AND credit > 0)
                            OR (debit = 0 AND credit = 0)
                       );

                    SELECT COUNT(*)
                      INTO v_invalid_account_count
                      FROM journal_lines jl
                      INNER JOIN chart_of_accounts coa
                        ON coa.id = jl.account_id
                       AND coa.organization_id = jl.organization_id
                     WHERE jl.journal_entry_id = OLD.id
                       AND jl.organization_id = OLD.organization_id
                       AND jl.organization_unit_id = OLD.organization_unit_id
                       AND (
                            coa.is_active <> 1
                            OR coa.allow_posting <> 1
                            OR coa.account_type_id IS NULL
                       );

                    IF v_line_count < 2
                       OR v_invalid_line_count > 0
                       OR v_invalid_account_count > 0
                       OR NEW.total_debit <= 0
                       OR NEW.total_credit <= 0
                       OR NEW.total_debit <> NEW.total_credit
                       OR v_line_debit <> NEW.total_debit
                       OR v_line_credit <> NEW.total_credit THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Journal lines or accounts are invalid or do not balance with journal header';
                    END IF;
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_journal_entries_no_posted_delete
            BEFORE DELETE ON journal_entries
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted journal entries cannot be deleted';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_journal_lines_guard_insert
            BEFORE INSERT ON journal_lines
            FOR EACH ROW
            BEGIN
                DECLARE v_status VARCHAR(12) DEFAULT NULL;

                SELECT status INTO v_status
                  FROM journal_entries
                 WHERE id = NEW.journal_entry_id
                   AND organization_id = NEW.organization_id
                   AND organization_unit_id = NEW.organization_unit_id
                 LIMIT 1;

                IF v_status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cannot add lines to a posted journal';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_journal_lines_guard_update
            BEFORE UPDATE ON journal_lines
            FOR EACH ROW
            BEGIN
                DECLARE v_old_status VARCHAR(12) DEFAULT NULL;
                DECLARE v_new_status VARCHAR(12) DEFAULT NULL;

                SELECT status INTO v_old_status
                  FROM journal_entries
                 WHERE id = OLD.journal_entry_id
                   AND organization_id = OLD.organization_id
                   AND organization_unit_id = OLD.organization_unit_id
                 LIMIT 1;

                SELECT status INTO v_new_status
                  FROM journal_entries
                 WHERE id = NEW.journal_entry_id
                   AND organization_id = NEW.organization_id
                   AND organization_unit_id = NEW.organization_unit_id
                 LIMIT 1;

                IF v_old_status = 'posted' OR v_new_status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted journal lines are immutable';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_journal_lines_guard_delete
            BEFORE DELETE ON journal_lines
            FOR EACH ROW
            BEGIN
                DECLARE v_status VARCHAR(12) DEFAULT NULL;

                SELECT status INTO v_status
                  FROM journal_entries
                 WHERE id = OLD.journal_entry_id
                   AND organization_id = OLD.organization_id
                   AND organization_unit_id = OLD.organization_unit_id
                 LIMIT 1;

                IF v_status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted journal lines cannot be deleted';
                END IF;
            END
        ");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_no_posted_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_entries_no_posted_insert');
    }
}
