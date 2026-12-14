<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Keep the legacy COA type columns consistent with the canonical account type
 * master, including writes made outside AccountingService.
 */
final class EnforceChartOfAccountsTypeConsistency extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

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

                SELECT code, normal_balance
                  INTO v_code, v_normal_balance
                  FROM account_types
                 WHERE id = NEW.account_type_id
                   AND is_active = 1
                 LIMIT 1;

                IF v_code IS NULL
                   OR BINARY NEW.account_type <> BINARY v_code
                   OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
                END IF;
            END
        ");
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_update');
        $apps->query('DROP TRIGGER IF EXISTS trg_coa_account_type_guard_insert');
    }
}
