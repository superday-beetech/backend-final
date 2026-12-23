<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;
use RuntimeException;

final class AddPurchaseOrderApprovalOrderForeignKey extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if (!$this->db->tableExists('purchase_order_approval_events') || !$this->db->tableExists('purchase_orders')) {
            throw new RuntimeException('Purchase order tables must exist before adding the audit foreign key.');
        }

        $existing = $this->db->query(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = 'purchase_order_approval_events'
               AND CONSTRAINT_NAME = 'fk_po_approval_order'"
        )->getRowArray();

        if ($existing) {
            return;
        }

        $orphans = $this->db->query(
            'SELECT COUNT(*) AS total
             FROM purchase_order_approval_events e
             LEFT JOIN purchase_orders po ON po.id = e.purchase_order_id
             WHERE po.id IS NULL'
        )->getRowArray();

        if ((int) ($orphans['total'] ?? 0) > 0) {
            throw new RuntimeException('Cannot add PO audit foreign key: orphan approval events exist.');
        }

        $this->db->query(
            'ALTER TABLE purchase_order_approval_events
             ADD CONSTRAINT fk_po_approval_order
             FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id)
             ON DELETE RESTRICT ON UPDATE CASCADE'
        );
    }

    public function down(): void
    {
        // Audit history is retained. The FK is intentionally not removed on rollback.
    }
}
