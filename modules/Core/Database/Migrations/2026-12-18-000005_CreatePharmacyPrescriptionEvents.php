<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

class CreatePharmacyPrescriptionEvents extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if ($this->db->tableExists('prescription_events')) return;

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'prescription_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'to_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'sale_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'actor_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'metadata' => ['type' => 'JSON', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['organization_id', 'organization_unit_id', 'prescription_id'], false, false, 'idx_rx_events_tenant');
        $this->forge->addKey(['event_type', 'created_at'], false, false, 'idx_rx_events_type_date');
        $this->forge->createTable('prescription_events', true);
    }

    public function down(): void
    {
        if ($this->db->tableExists('prescription_events')) {
            $this->forge->dropTable('prescription_events', true);
        }
    }
}
