<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Customer type master data. Global defaults are shared; organizations may
 * add their own types. Legacy customers.customer_type is retained for
 * compatibility and historical values are migrated without data loss.
 */
final class CreateCustomerTypes extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query("
            CREATE TABLE IF NOT EXISTS customer_types (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                organization_id BIGINT UNSIGNED NULL,
                code VARCHAR(40) NOT NULL,
                name VARCHAR(100) NOT NULL,
                description VARCHAR(255) NULL,
                is_system TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT UNSIGNED NULL,
                updated_by INT UNSIGNED NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_customer_types_org_active (organization_id, is_active),
                UNIQUE KEY uq_customer_types_org_code (organization_id, code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $defaults = [
            ['RETAIL', 'Retail'],
            ['WHOLESALE', 'Grosir'],
            ['RESELLER', 'Reseller'],
            ['DISTRIBUTOR', 'Distributor'],
            ['UMKM', 'UMKM'],
            ['COOPERATIVE', 'Koperasi'],
            ['CORPORATE', 'Perusahaan'],
            ['GOVERNMENT', 'Instansi'],
            ['INDIVIDUAL', 'Individu'],
        ];

        foreach ($defaults as [$code, $name]) {
            $exists = $apps->table('customer_types')
                ->where('organization_id', null)
                ->where('code', $code)
                ->countAllResults();

            if ($exists === 0) {
                $apps->table('customer_types')->insert([
                    'organization_id' => null,
                    'code' => $code,
                    'name' => $name,
                    'is_system' => 1,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        if (!$this->appsFieldExists($apps, 'customers', 'customer_type')) {
            throw new RuntimeException('Customer type migration aborted: customers.customer_type does not exist.');
        }

        $legacyTypeColumn = $apps->query(
            "SELECT CHARACTER_MAXIMUM_LENGTH AS max_length FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'customer_type'"
        )->getRowArray();
        if ((int) ($legacyTypeColumn['max_length'] ?? 0) < 100) {
            $apps->query('ALTER TABLE customers MODIFY customer_type VARCHAR(100) NULL');
        }

        if (!$this->appsFieldExists($apps, 'customers', 'customer_type_id')) {
            $apps->query('ALTER TABLE customers ADD COLUMN customer_type_id BIGINT UNSIGNED NULL AFTER customer_type');
        }

        // Preserve every distinct legacy type as an organization-owned type
        // where it does not match one of the shared defaults.
        $legacyRows = $apps->query("
            SELECT organization_id, TRIM(customer_type) AS legacy_name
            FROM customers
            WHERE customer_type IS NOT NULL AND TRIM(customer_type) <> ''
            GROUP BY organization_id, TRIM(customer_type)
        ")->getResultArray();

        foreach ($legacyRows as $legacy) {
            $name = trim((string) $legacy['legacy_name']);
            $organizationId = $legacy['organization_id'] !== null
                ? (int) $legacy['organization_id']
                : null;
            $existingBuilder = $apps->table('customer_types')
                ->groupStart()
                    ->where('organization_id', null);
            if ($organizationId !== null) {
                $existingBuilder->orWhere('organization_id', $organizationId);
            }
            $existing = $existingBuilder->groupEnd()
                ->where('name', $name)
                ->get()->getRowArray();

            if ($existing === null) {
                $baseCode = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_'));
                $baseCode = substr($baseCode !== '' ? $baseCode : 'OTHER', 0, 40);
                $code = $baseCode;
                $suffix = 1;
                while ($apps->table('customer_types')
                    ->where('organization_id', $organizationId)
                    ->where('code', $code)
                    ->countAllResults() > 0) {
                    $code = substr($baseCode, 0, 34) . '_' . $suffix++;
                }

                $apps->table('customer_types')->insert([
                    'organization_id' => $organizationId,
                    'code' => $code,
                    'name' => $name,
                    'is_system' => 0,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $apps->query("
            UPDATE customers c
            INNER JOIN customer_types t
                ON t.name = TRIM(c.customer_type)
               AND (t.organization_id = c.organization_id OR t.organization_id IS NULL)
            SET c.customer_type_id = t.id
            WHERE c.customer_type_id IS NULL
              AND c.customer_type IS NOT NULL
              AND TRIM(c.customer_type) <> ''
        ");

        $fkExists = $apps->query("
            SELECT COUNT(*) AS total
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'customers'
              AND CONSTRAINT_NAME = 'fk_customers_customer_type'
        ")->getRowArray();

        if ((int) ($fkExists['total'] ?? 0) === 0) {
            $apps->query("
                ALTER TABLE customers
                ADD CONSTRAINT fk_customers_customer_type
                FOREIGN KEY (customer_type_id) REFERENCES customer_types(id)
                ON UPDATE CASCADE ON DELETE RESTRICT
            ");
        }
    }

    private function appsFieldExists($apps, string $table, string $field): bool
    {
        $row = $apps->query(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $field]
        )->getRowArray();

        return (int) ($row['total'] ?? 0) > 0;
    }

    public function down(): void
    {
        $apps = Database::connect('apps');
        $fk = $apps->query("
            SELECT COUNT(*) AS total
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'customers'
              AND CONSTRAINT_NAME = 'fk_customers_customer_type'
        ")->getRowArray();

        if ((int) ($fk['total'] ?? 0) > 0) {
            $apps->query('ALTER TABLE customers DROP FOREIGN KEY fk_customers_customer_type');
        }

        if ($this->appsFieldExists($apps, 'customers', 'customer_type_id')) {
            $apps->query('ALTER TABLE customers DROP COLUMN customer_type_id');
        }

        $apps->query('DROP TABLE IF EXISTS customer_types');
    }
}
