<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Stores presentation metadata beside global setting definitions.
 *
 * Values remain in the existing settings table. Tenant metadata and values
 * continue to live in tbl_settings; this migration creates no new store.
 */
final class AddGlobalSettingFieldMetadata extends Migration
{
    private const TABLE = 'settings';

    public function up(): void
    {
        if (!$this->db->tableExists(self::TABLE)) {
            throw new RuntimeException(
                'Tabel settings tidak ditemukan pada koneksi database aktif.'
            );
        }

        $fields = [];

        if (!$this->db->fieldExists('field_input', self::TABLE)) {
            $fields['field_input'] = [
                'type' => 'VARCHAR',
                'constraint' => 32,
                'null' => true,
            ];
        }

        if (!$this->db->fieldExists('field_label', self::TABLE)) {
            $fields['field_label'] = [
                'type' => 'VARCHAR',
                'constraint' => 128,
                'null' => true,
            ];
        }

        if (!$this->db->fieldExists('field_options', self::TABLE)) {
            $fields['field_options'] = [
                'type' => 'TEXT',
                'null' => true,
            ];
        }

        if (!$this->db->fieldExists('field_rows', self::TABLE)) {
            $fields['field_rows'] = [
                'type' => 'SMALLINT',
                'constraint' => 5,
                'unsigned' => true,
                'null' => true,
            ];
        }

        if (!$this->db->fieldExists('field_placeholder', self::TABLE)) {
            $fields['field_placeholder'] = [
                'type' => 'VARCHAR',
                'constraint' => 255,
                'null' => true,
            ];
        }

        if (!$this->db->fieldExists('field_multiple', self::TABLE)) {
            $fields['field_multiple'] = [
                'type' => 'TINYINT',
                'constraint' => 1,
                'unsigned' => true,
                'default' => 0,
            ];
        }

        if (!$this->db->fieldExists('field_description', self::TABLE)) {
            $fields['field_description'] = [
                'type' => 'TEXT',
                'null' => true,
            ];
        }

        if ($fields !== []) {
            $this->forge->addColumn(self::TABLE, $fields);
        }
    }

    public function down(): void
    {
        // Keep field metadata on rollback: it is user-managed configuration,
        // not disposable migration scaffolding.
    }
}
