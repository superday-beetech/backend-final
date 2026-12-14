<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Create the double-entry accounting ledger in the business database.
 *
 * This migration is additive. It does not rewrite operational transactions
 * or seed historical journal entries.
 */
final class CreateAccountingCore extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query(
            "CREATE TABLE IF NOT EXISTS chart_of_accounts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                code VARCHAR(30) NOT NULL,
                name VARCHAR(150) NOT NULL,
                account_type VARCHAR(30) NOT NULL,
                normal_balance VARCHAR(10) NOT NULL,
                parent_id BIGINT UNSIGNED NULL,
                is_system TINYINT(1) NOT NULL DEFAULT 0,
                allow_posting TINYINT(1) NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                description VARCHAR(500) NULL,
                created_by BIGINT UNSIGNED NULL,
                updated_by BIGINT UNSIGNED NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_coa_organization_code (organization_id, code),
                UNIQUE KEY uq_coa_id_org (id, organization_id),
                KEY idx_coa_parent (organization_id, parent_id),
                KEY idx_coa_type (organization_id, account_type, is_active),
                CONSTRAINT fk_coa_parent_tenant
                    FOREIGN KEY (parent_id, organization_id) REFERENCES chart_of_accounts(id, organization_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query(
            "CREATE TABLE IF NOT EXISTS accounting_account_mappings (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mapping_key VARCHAR(80) NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_accounting_mapping_scope (organization_id, organization_unit_id, mapping_key),
                KEY idx_accounting_mapping_account (account_id),
                CONSTRAINT fk_accounting_mapping_account_tenant
                    FOREIGN KEY (account_id, organization_id) REFERENCES chart_of_accounts(id, organization_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query(
            "CREATE TABLE IF NOT EXISTS accounting_periods (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                period_year SMALLINT UNSIGNED NOT NULL,
                period_month TINYINT UNSIGNED NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status VARCHAR(12) NOT NULL DEFAULT 'open',
                closed_at DATETIME NULL,
                closed_by BIGINT UNSIGNED NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_accounting_period (organization_id, organization_unit_id, period_year, period_month),
                UNIQUE KEY uq_accounting_period_id_tenant (id, organization_id, organization_unit_id),
                KEY idx_accounting_period_status (organization_id, organization_unit_id, status, start_date, end_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query(
            "CREATE TABLE IF NOT EXISTS journal_entries (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                journal_number VARCHAR(50) NOT NULL,
                journal_date DATE NOT NULL,
                period_id BIGINT UNSIGNED NOT NULL,
                description VARCHAR(500) NOT NULL,
                source_type VARCHAR(50) NOT NULL,
                source_id BIGINT UNSIGNED NOT NULL,
                source_number VARCHAR(80) NOT NULL,
                journal_code VARCHAR(50) NOT NULL,
                status VARCHAR(12) NOT NULL DEFAULT 'posted',
                total_debit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                total_credit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                reversed_from_id BIGINT UNSIGNED NULL,
                posted_at DATETIME NOT NULL,
                posted_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_journal_number (organization_id, organization_unit_id, journal_number),
                UNIQUE KEY uq_journal_id_tenant (id, organization_id, organization_unit_id),
                UNIQUE KEY uq_journal_source_event (organization_id, organization_unit_id, source_type, source_id, journal_code),
                KEY idx_journal_date (organization_id, organization_unit_id, journal_date, status),
                KEY idx_journal_source (organization_id, organization_unit_id, source_type, source_id),
                KEY idx_journal_period (period_id),
                CONSTRAINT fk_journal_period_tenant
                    FOREIGN KEY (period_id, organization_id, organization_unit_id)
                    REFERENCES accounting_periods(id, organization_id, organization_unit_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT fk_journal_reversal_tenant
                    FOREIGN KEY (reversed_from_id, organization_id, organization_unit_id)
                    REFERENCES journal_entries(id, organization_id, organization_unit_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $apps->query(
            "CREATE TABLE IF NOT EXISTS journal_lines (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                journal_entry_id BIGINT UNSIGNED NOT NULL,
                organization_id BIGINT UNSIGNED NOT NULL,
                organization_unit_id BIGINT UNSIGNED NOT NULL,
                line_number SMALLINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                description VARCHAR(255) NULL,
                debit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                credit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                partner_type VARCHAR(30) NULL,
                partner_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_journal_line_number (journal_entry_id, line_number),
                KEY idx_journal_lines_account (organization_id, organization_unit_id, account_id, journal_entry_id),
                KEY idx_journal_lines_partner (organization_id, organization_unit_id, partner_type, partner_id),
                CONSTRAINT fk_journal_line_entry_tenant
                    FOREIGN KEY (journal_entry_id, organization_id, organization_unit_id)
                    REFERENCES journal_entries(id, organization_id, organization_unit_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT fk_journal_line_account_tenant
                    FOREIGN KEY (account_id, organization_id) REFERENCES chart_of_accounts(id, organization_id)
                    ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function down(): void
    {
        // Accounting history is financial evidence. Rollback intentionally
        // does not drop ledger tables or destroy posted journals.
    }
}
