<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

final class CreatePurchaseOrderApprovalEvents extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if ($this->db->tableExists('purchase_order_approval_events')) {
            return;
        }

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'purchase_order_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 30],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 20],
            'to_status' => ['type' => 'VARCHAR', 'constraint' => 20],
            'actor_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['organization_id', 'organization_unit_id', 'purchase_order_id'], false, false, 'idx_po_approval_tenant_order');
        $this->forge->addKey(['purchase_order_id', 'created_at', 'id'], false, false, 'idx_po_approval_timeline');
        $this->forge->createTable('purchase_order_approval_events', true);
    }

    public function down(): void
    {
        // Keep audit history during rollback; dropping it would destroy approvals.
    }
}
