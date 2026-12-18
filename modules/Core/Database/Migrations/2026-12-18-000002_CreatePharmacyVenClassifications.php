<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pharmacy VEN criticality is pharmacist-managed; ABC is calculated from
 * historical stock issue value and is not stored as a duplicate classification.
 */
class CreatePharmacyVenClassifications extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if ($this->db->tableExists('pharmacy_ven_classifications')) {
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
            'ven_class' => [
                'type' => 'ENUM',
                'constraint' => ['V', 'E', 'N'],
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'reviewed_by' => [
                'type' => 'BIGINT',
                'unsigned' => true,
                'null' => true,
            ],
            'reviewed_at' => [
                'type' => 'DATETIME',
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
            'uq_pharmacy_ven_scope_product'
        );
        $this->forge->addKey(
            ['organization_id', 'organization_unit_id', 'ven_class', 'is_active'],
            false,
            false,
            'idx_pharmacy_ven_scope_class'
        );

        $this->forge->createTable('pharmacy_ven_classifications', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('pharmacy_ven_classifications', true);
    }
}
