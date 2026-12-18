<?php

declare(strict_types=1);

namespace Modules\\Core\\Database\\Migrations;

use CodeIgniter\\Database\\Migration;

class AddPrescriptionWorkflowControls extends Migration
{
    protected $DBGroup = 'apps';

    public function up(): void
    {
        if (!$this->db->tableExists('prescriptions')) {
            return;
        }

        $fields = [
            'reviewed_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'after' => 'updated_by'],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'reviewed_by'],
            'review_notes' => ['type' => 'TEXT', 'null' => true, 'after' => 'reviewed_at'],
            'rejection_reason' => ['type' => 'TEXT', 'null' => true, 'after' => 'review_notes'],
            'dispensed_by' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'after' => 'rejection_reason'],
            'dispensed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'dispensed_by'],
        ];

        foreach ($fields as $name => $definition) {
            if (!$this->db->fieldExists($name, 'prescriptions')) {
                $this->forge->addColumn('prescriptions', [$name => $definition]);
            }
        }

        if (!$this->db->indexExists('uq_prescriptions_number', 'prescriptions')) {
            $this->db->query('ALTER TABLE prescriptions ADD UNIQUE KEY uq_prescriptions_number (prescription_number)');
        }
    }

    public function down(): void
    {
        if (!$this->db->tableExists('prescriptions')) {
            return;
        }

        foreach (['dispensed_at', 'dispensed_by', 'rejection_reason', 'review_notes', 'reviewed_at', 'reviewed_by'] as $field) {
            if ($this->db->fieldExists($field, 'prescriptions')) {
                $this->forge->dropColumn('prescriptions', $field);
            }
        }

        if ($this->db->indexExists('uq_prescriptions_number', 'prescriptions')) {
            $this->db->query('ALTER TABLE prescriptions DROP INDEX uq_prescriptions_number');
        }
    }
}
