<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Serialize journal-line writes against journal posting and protect the
 * canonical account-type master from invalidating existing COA records.
 */
final class HardenAccountingJournalAndAccountTypeGuards extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        // A line writer must lock its parent journal. Posting locks the same
        // parent row before validating totals, so the two operations serialize.
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_delete');

        $apps->query("
            CREATE TRIGGER trg_journal_lines_guard_insert
            BEFORE INSERT ON journal_lines
            FOR EACH ROW
            BEGIN
                DECLARE v_status VARCHAR(12) DEFAULT NULL;

                SELECT status
                  INTO v_status
                  FROM journal_entries
                 WHERE id = NEW.journal_entry_id
                   AND organization_id = NEW.organization_id
                   AND organization_unit_id = NEW.organization_unit_id
                 LIMIT 1
                 FOR UPDATE;

                IF v_status IS NULL THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
                END IF;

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
                DECLARE v_status VARCHAR(12) DEFAULT NULL;

                IF NEW.journal_entry_id <> OLD.journal_entry_id
                   OR NEW.organization_id <> OLD.organization_id
                   OR NEW.organization_unit_id <> OLD.organization_unit_id THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Journal line parent and tenant identity are immutable';
                END IF;

                SELECT status
                  INTO v_status
                  FROM journal_entries
                 WHERE id = OLD.journal_entry_id
                   AND organization_id = OLD.organization_id
                   AND organization_unit_id = OLD.organization_unit_id
                 LIMIT 1
                 FOR UPDATE;

                IF v_status IS NULL THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
                END IF;

                IF v_status = 'posted' THEN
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

                SELECT status
                  INTO v_status
                  FROM journal_entries
                 WHERE id = OLD.journal_entry_id
                   AND organization_id = OLD.organization_id
                   AND organization_unit_id = OLD.organization_unit_id
                 LIMIT 1
                 FOR UPDATE;

                IF v_status IS NULL THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
                END IF;

                IF v_status = 'posted' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted journal lines cannot be deleted';
                END IF;
            END
        ");

        // Lock the master row during COA writes. An account-type update and a
        // concurrent COA insert therefore cannot pass each other unnoticed.
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_update');

        $apps->query("
            CREATE TRIGGER trg_coa_account_type_guard_insert
            BEFORE INSERT ON chart_of_accounts
            FOR EACH ROW
            BEGIN
                DECLARE v_code VARCHAR(30) DEFAULT NULL;
                DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;

                SELECT code, normal_balance
                  INTO v_code, v_normal_balance
                  FROM account_types
                 WHERE id = NEW.account_type_id
                   AND is_active = 1
                 LIMIT 1
                 FOR UPDATE;

                IF v_code IS NULL
                   OR BINARY NEW.account_type <> BINARY v_code
                   OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_coa_account_type_guard_update
            BEFORE UPDATE ON chart_of_accounts
            FOR EACH ROW
            BEGIN
                DECLARE v_code VARCHAR(30) DEFAULT NULL;
                DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;

                SELECT code, normal_balance
                  INTO v_code, v_normal_balance
                  FROM account_types
                 WHERE id = NEW.account_type_id
                   AND is_active = 1
                 LIMIT 1
                 FOR UPDATE;

                IF v_code IS NULL
                   OR BINARY NEW.account_type <> BINARY v_code
                   OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
                END IF;
            END
        ");

        // Once referenced, an account type's identity, code, normal balance,
        // and active state cannot be changed underneath existing COA rows.
        $apps->query('DROP TRIGGER IF EXISTS trg_account_types_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_account_types_guard_delete');

        $apps->query("
            CREATE TRIGGER trg_account_types_guard_update
            BEFORE UPDATE ON account_types
            FOR EACH ROW
            BEGIN
                DECLARE v_coa_id BIGINT UNSIGNED DEFAULT NULL;
                DECLARE v_is_referenced TINYINT(1) DEFAULT 0;

                SELECT id
                  INTO v_coa_id
                  FROM chart_of_accounts
                 WHERE account_type_id = OLD.id
                 LIMIT 1
                 FOR UPDATE;

                SET v_is_referenced = (v_coa_id IS NOT NULL);

                IF v_is_referenced = 1
                   AND (
                       OLD.id <> NEW.id
                       OR BINARY OLD.code <> BINARY NEW.code
                       OR BINARY OLD.normal_balance <> BINARY NEW.normal_balance
                       OR OLD.is_active <> NEW.is_active
                   ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Referenced account type identity, code, normal balance, and active state are immutable';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_account_types_guard_delete
            BEFORE DELETE ON account_types
            FOR EACH ROW
            BEGIN
                DECLARE v_coa_id BIGINT UNSIGNED DEFAULT NULL;

                SELECT id
                  INTO v_coa_id
                  FROM chart_of_accounts
                 WHERE account_type_id = OLD.id
                 LIMIT 1
                 FOR UPDATE;

                IF v_coa_id IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Account type is referenced by chart of accounts and cannot be deleted';
                END IF;
            END
        ");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');

        $apps->query('DROP TRIGGER IF EXISTS trg_account_types_guard_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_account_types_guard_update');

        // Restore the previous COA triggers without locking reads.
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_insert');

        $apps->query("
            CREATE TRIGGER trg_coa_account_type_guard_insert
            BEFORE INSERT ON chart_of_accounts
            FOR EACH ROW
            BEGIN
                DECLARE v_code VARCHAR(30) DEFAULT NULL;
                DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;
                SELECT code, normal_balance INTO v_code, v_normal_balance
                  FROM account_types
                 WHERE id = NEW.account_type_id AND is_active = 1
                 LIMIT 1;
                IF v_code IS NULL
                   OR BINARY NEW.account_type <> BINARY v_code
                   OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
                END IF;
            END
        ");

        $apps->query("
            CREATE TRIGGER trg_coa_account_type_guard_update
            BEFORE UPDATE ON chart_of_accounts
            FOR EACH ROW
            BEGIN
                DECLARE v_code VARCHAR(30) DEFAULT NULL;
                DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;
                SELECT code, normal_balance INTO v_code, v_normal_balance
                  FROM account_types
                 WHERE id = NEW.account_type_id AND is_active = 1
                 LIMIT 1;
                IF v_code IS NULL
                   OR BINARY NEW.account_type <> BINARY v_code
                   OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
                END IF;
            END
        ");

        // Restore the journal-line guards installed by migration 000006.
        // These are intentionally the exact pre-hardening rules.
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_delete');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_journal_lines_guard_insert');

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
}