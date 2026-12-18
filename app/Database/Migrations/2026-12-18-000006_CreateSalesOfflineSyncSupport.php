<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Completes the database support required by the POS offline outbox.
 *
 * The request table is an idempotency ledger, not an offline queue:
 * pending payloads stay on the client; the server records accepted results.
 */
final class CreateSalesOfflineSyncSupport extends Migration
{
    public function up(): void
    {
        $this->db->query("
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

        // The original migration used VARCHAR(40), while current document numbers
        // may use up to 50 characters.
        if ($this->db->tableExists('sales_number_reservations')
            && $this->db->fieldExists('sale_number', 'sales_number_reservations')) {
            $this->db->query(
                'ALTER TABLE `sales_number_reservations` MODIFY `sale_number` VARCHAR(50) NOT NULL'
            );
        }

        // Older installations created this table before tenant scoping was added.
        // Keep historical rows readable; all new writes provide both tenant IDs.
        $reservationTable = 'sales_number_reservations';
        if ($this->db->tableExists($reservationTable)) {
            $this->addColumnIfMissing($reservationTable, 'location_code', [
                'type' => 'VARCHAR', 'constraint' => 20, 'null' => true,
            ]);
            $this->addColumnIfMissing($reservationTable, 'organization_id', [
                'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
            ]);
            $this->addColumnIfMissing($reservationTable, 'organization_unit_id', [
                'type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true,
            ]);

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
        }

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

    private function addColumnIfMissing(string $table, string $column, array $definition): void
    {
        if (!$this->db->fieldExists($column, $table)) {
            $this->forge->addColumn($table, [$column => $definition]);
        }
    }

    private function addIndexIfMissing(string $table, string $name, string $definition): void
    {
        $rows = $this->db->query('SHOW INDEX FROM ' . $this->db->protectIdentifiers($table))->getResultArray();
        foreach ($rows as $row) {
            if (($row['Key_name'] ?? null) === $name) {
                return;
            }
        }

        $this->db->query('ALTER TABLE ' . $this->db->protectIdentifiers($table) . ' ADD ' . $definition);
    }

    public function down(): void
    {
        // Intentionally non-destructive: this migration also repairs installations
        // where the sync ledger and reservation table already contain production data.
    }
}
