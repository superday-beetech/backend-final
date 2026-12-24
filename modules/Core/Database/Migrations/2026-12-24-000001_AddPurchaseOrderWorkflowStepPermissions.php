<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

final class AddPurchaseOrderWorkflowStepPermissions extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if (!$this->db->tableExists('purchase_order_workflow_steps')) {
            return;
        }

        if (!$this->db->fieldExists('required_permission', 'purchase_order_workflow_steps')) {
            $this->db->query(
                "ALTER TABLE purchase_order_workflow_steps
                 ADD COLUMN required_permission VARCHAR(190) NULL AFTER step_label"
            );
        }

        $this->db->query(
            "UPDATE purchase_order_workflow_steps
             SET required_permission = 'procurement.purchase-api.approve'
             WHERE required_permission IS NULL OR required_permission = ''"
        );
    }

    public function down(): void
    {
        // Keep snapshot permissions: historical authorization metadata is immutable.
    }
}
