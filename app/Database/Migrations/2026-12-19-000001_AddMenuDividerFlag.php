<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds explicit divider metadata to legacy navigation menus.
 *
 * The base SQL dump already contains this field. This migration is for
 * existing installations created before the field was introduced.
 */
final class AddMenuDividerFlag extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('menus') || $this->db->fieldExists('is_divider', 'menus')) {
            return;
        }

        $this->forge->addColumn('menus', [
            'is_divider' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'null'       => false,
            ],
        ]);
    }

    public function down(): void
    {
        // Keep the field: it may already have existed in the base SQL dump
        // before this compatibility migration was introduced.
    }
}
