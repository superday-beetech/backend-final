<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

/**
 * Operational mode per pharmacy organization unit.
 * Distribution is the default ACN workflow; patient services remain opt-in.
 */
class CreatePharmacyOperatingSettings extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if ($this->db->tableExists('pharmacy_operating_settings')) {
            return;
        }

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'default_mode' => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'distribution'],
            'patient_service_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'distribution_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'require_pharmacist_review' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'updated_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(
            ['organization_id', 'organization_unit_id'],
            false,
            true,
            'uq_pharmacy_operating_settings_scope'
        );
        $this->forge->createTable('pharmacy_operating_settings', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('pharmacy_operating_settings', true);
    }
}
