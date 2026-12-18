<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pharmacy-specific replenishment parameters.
 * Inventory quantities remain owned by the generic Inventory module.
 */
class CreatePharmacyReplenishmentSettings extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if ($this->db->tableExists('pharmacy_replenishment_settings')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type' => 'BIGINT',
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'organization_id' => [
                'type' => 'BIGINT',
                'unsigned' => true,
            ],
            'organization_unit_id' => [
                'type' => 'BIGINT',
                'unsigned' => true,
            ],
            'product_id' => [
                'type' => 'BIGINT',
                'unsigned' => true,
            ],
            'minimum_stock' => [
                'type' => 'DECIMAL',
                'constraint' => '18,3',
                'default' => 0,
            ],
            'safety_stock' => [
                'type' => 'DECIMAL',
                'constraint' => '18,3',
                'default' => 0,
            ],
            'lead_time_days' => [
                'type' => 'SMALLINT',
                'unsigned' => true,
                'default' => 7,
            ],
            'target_cover_days' => [
                'type' => 'SMALLINT',
                'unsigned' => true,
                'default' => 30,
            ],
            'preferred_supplier_id' => [
                'type' => 'BIGINT',
                'unsigned' => true,
                'null' => true,
            ],
            'is_active' => [
                'type' => 'TINYINT',
                'constraint' => 1,
                'default' => 1,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(
            ['organization_id', 'organization_unit_id', 'product_id'],
            false,
            true,
            'uq_pharmacy_replenishment_scope_product'
        );
        $this->forge->addKey(
            ['organization_id', 'organization_unit_id', 'is_active'],
            false,
            false,
            'idx_pharmacy_replenishment_scope_active'
        );

        $this->forge->createTable('pharmacy_replenishment_settings', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('pharmacy_replenishment_settings', true);
    }
}
