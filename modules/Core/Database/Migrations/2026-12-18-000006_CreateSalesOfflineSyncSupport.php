<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * POS online-first idempotency ledger and offline checkout reservation support.
 *
 * This migration intentionally targets the business database (cakra_apps).
 * Pending offline payloads live in the browser IndexedDB outbox; this server
 * table stores idempotency results only.
 */
final class CreateSalesOfflineSyncSupport extends Migration
{
    private BaseConnection $apps;

    public function up(): void
    {
        $this->apps = Database::connect('apps');

        if ($this->apps->getDatabase() !== 'cakra_apps') {
            throw new \RuntimeException('POS offline sync migration must target cakra_apps.');
        }

        $this->apps->query("
            CREATE TABLE IF NOT EXISTS `sale_sync_requests` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` BIGINT UNSIGNED NOT NULL,
                `idempotency_key` VARCHAR(128) NOT NULL,
                `payload_hash` CHAR(64) NOT NULL,
                `organization_id` BIGINT UNSIGNED NOT NULL,
                `organization_unit_id` BIGINT UNSIGNED NOT NULL,
                `sale_id` BIGINT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_sale_sync_user_key` (`user_id`, `idempotency_key`),
                KEY `idx_ssr_sale_created` (`sale_id`, `created_at`),
                KEY `idx_sale_sync_requests_tenant_unit` (`organization_id`, `organization_unit_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $reservationTable = 'sales_number_reservations';
        if (!$this->apps->tableExists($reservationTable)) {
            throw new \RuntimeException('Required table cakra_apps.sales_number_reservations was not found.');
        }

        // Original App migration used VARCHAR(40), while the current document
        // number contract allows up to 50 characters.
        if ($this->apps->fieldExists('sale_number', $reservationTable)) {
            $this->apps->query(
                'ALTER TABLE `sales_number_reservations` MODIFY `sale_number` VARCHAR(50) NOT NULL'
            );
        }

        // Upgrade older installations without removing their reservation history.
        $this->addColumnIfMissing($reservationTable, 'location_code',
            'VARCHAR(20) NULL');
        $this->addColumnIfMissing($reservationTable, 'organization_id',
            'BIGINT UNSIGNED NULL');
        $this->addColumnIfMissing($reservationTable, 'organization_unit_id',
            'BIGINT UNSIGNED NULL');

        $this->addIndexIfMissing(
            $reservationTable,
            'uq_snr_tenant_number',
            'UNIQUE KEY `uq_snr_tenant_number` (`organization_id`, `sale_number`)'
        );
        $this->addIndexIfMissing(
            $reservationTable,
            'idx_snr_org_unit_status',
            'KEY `idx_snr_org_unit_status` (`organization_id`, `organization_unit_id`, `status`)'
        );

        $this->addIndexIfMissing(
            'sale_sync_requests',
            'uq_sale_sync_user_key',
            'UNIQUE KEY `uq_sale_sync_user_key` (`user_id`, `idempotency_key`)'
        );
        $this->addIndexIfMissing(
            'sale_sync_requests',
            'idx_ssr_sale_created',
            'KEY `idx_ssr_sale_created` (`sale_id`, `created_at`)'
        );
        $this->addIndexIfMissing(
            'sale_sync_requests',
            'idx_sale_sync_requests_tenant_unit',
            'KEY `idx_sale_sync_requests_tenant_unit` (`organization_id`, `organization_unit_id`)'
        );
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        if (!$this->apps->fieldExists($column, $table)) {
            $this->apps->query(
                'ALTER TABLE ' . $this->apps->protectIdentifiers($table)
                . ' ADD COLUMN ' . $this->apps->protectIdentifiers($column) . ' ' . $definition
            );
        }
    }

    private function addIndexIfMissing(string $table, string $name, string $definition): void
    {
        $exists = $this->apps->query(
            'SHOW INDEX FROM ' . $this->apps->protectIdentifiers($table) . ' WHERE Key_name = ?',
            [$name]
        )->getRowArray();

        if ($exists) {
            return;
        }

        $this->apps->query(
            'ALTER TABLE ' . $this->apps->protectIdentifiers($table) . ' ADD ' . $definition
        );
    }

    public function down(): void
    {
        // Non-destructive: this migration repairs live reservation and
        // idempotency records that must remain available for safe retries.
    }
}
