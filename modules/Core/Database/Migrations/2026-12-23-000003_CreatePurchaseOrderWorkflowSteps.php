<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePurchaseOrderWorkflowSteps extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if (!$this->db->tableExists('purchase_order_workflow_configs')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'workflow_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => 'Default Purchase Order'],
                'steps_json' => ['type' => 'JSON'],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'updated_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
                'updated_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['organization_id', 'organization_unit_id', 'is_active'], false, false, 'idx_po_workflow_config_tenant');
            $this->forge->createTable('purchase_order_workflow_configs', true);
        }

        if (!$this->db->tableExists('purchase_order_workflow_steps')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'purchase_order_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'workflow_config_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'workflow_round' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
                'step_order' => ['type' => 'SMALLINT', 'unsigned' => true],
                'step_key' => ['type' => 'VARCHAR', 'constraint' => 40],
                'step_label' => ['type' => 'VARCHAR', 'constraint' => 120],
                'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'waiting'],
                'actor_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'acted_at' => ['type' => 'DATETIME', 'null' => true],
                'reason' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
                'updated_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['organization_id', 'organization_unit_id', 'purchase_order_id', 'workflow_round', 'step_order'], false, true, 'uq_po_workflow_step_order');
            $this->forge->addKey(['purchase_order_id', 'status', 'step_order'], false, false, 'idx_po_workflow_step_current');
            $this->forge->createTable('purchase_order_workflow_steps', true);
        }

        $workflowTable = $this->db->query('SHOW CREATE TABLE purchase_order_workflow_steps')->getRowArray();
        if (!str_contains((string) ($workflowTable['Create Table'] ?? ''), 'fk_po_workflow_step_order')) {
            $this->db->query(
                'ALTER TABLE purchase_order_workflow_steps
                 ADD CONSTRAINT fk_po_workflow_step_order
                 FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id)
                 ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }
    }

    public function down(): void
    {
        // Workflow snapshots and their audit history are intentionally retained.
    }
}
