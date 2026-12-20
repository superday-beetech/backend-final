<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePharmacyPrescriptionEvents extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if (!$this->db->tableExists('prescription_events')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'prescription_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'organization_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'organization_unit_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'event_type' => ['type' => 'VARCHAR', 'constraint' => 40],
                'from_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'to_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'sale_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'actor_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'metadata' => ['type' => 'JSON', 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['organization_id', 'organization_unit_id', 'prescription_id'], false, false, 'idx_rx_events_tenant');
            $this->forge->addKey(['event_type', 'created_at'], false, false, 'idx_rx_events_type_date');
            $this->forge->createTable('prescription_events', true);
        }

        // Preserve a baseline timeline for prescriptions created before this
        // event ledger was introduced. Detailed historical actions are only
        // backfilled when their original actor/timestamp columns are present.
        $this->db->query("
            INSERT INTO prescription_events
                (prescription_id, organization_id, organization_unit_id, event_type,
                 from_status, to_status, actor_id, notes, created_at)
            SELECT id, organization_id, organization_unit_id, 'created',
                   NULL, 'pending', created_by,
                   'Riwayat awal resep (backfill).', COALESCE(created_at, NOW())
            FROM prescriptions p
            WHERE NOT EXISTS (
                SELECT 1 FROM prescription_events e
                WHERE e.prescription_id = p.id
                  AND e.organization_id = p.organization_id
                  AND e.organization_unit_id = p.organization_unit_id
                  AND e.event_type = 'created'
            )
        ");

        $this->db->query("
            INSERT INTO prescription_events
                (prescription_id, organization_id, organization_unit_id, event_type,
                 from_status, to_status, actor_id, notes, created_at)
            SELECT id, organization_id, organization_unit_id,
                   CASE WHEN status = 'rejected' THEN 'rejected' ELSE 'approved' END,
                   'pending', status, COALESCE(reviewed_by, updated_by, created_by),
                   COALESCE(review_notes, rejection_reason, 'Riwayat pemeriksaan (backfill).'),
                   COALESCE(reviewed_at, updated_at, created_at, NOW())
            FROM prescriptions p
            WHERE reviewed_at IS NOT NULL
              AND status IN ('reviewed', 'rejected')
              AND NOT EXISTS (
                  SELECT 1 FROM prescription_events e
                  WHERE e.prescription_id = p.id
                    AND e.organization_id = p.organization_id
                    AND e.organization_unit_id = p.organization_unit_id
                    AND e.event_type IN ('approved', 'rejected')
              )
        ");

        $this->db->query("
            INSERT INTO prescription_events
                (prescription_id, organization_id, organization_unit_id, event_type,
                 from_status, to_status, sale_id, actor_id, notes, created_at)
            SELECT id, organization_id, organization_unit_id, 'dispensed',
                   'reviewed', 'dispensed', sale_id, COALESCE(dispensed_by, updated_by, created_by),
                   'Riwayat penyerahan (backfill).', COALESCE(dispensed_at, updated_at, created_at, NOW())
            FROM prescriptions p
            WHERE status = 'dispensed' AND sale_id IS NOT NULL
              AND NOT EXISTS (
                  SELECT 1 FROM prescription_events e
                  WHERE e.prescription_id = p.id
                    AND e.organization_id = p.organization_id
                    AND e.organization_unit_id = p.organization_unit_id
                    AND e.event_type = 'dispensed'
              )
        ");
    }

    public function down(): void
    {
        // Intentionally preserve the event ledger. The table may have been
        // created manually before this migration was registered, and dropping
        // it would destroy operational prescription history.
    }
}
