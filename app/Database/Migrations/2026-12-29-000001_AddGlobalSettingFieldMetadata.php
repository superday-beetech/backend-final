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

        $this->seedApplicationSettings();
    }

    /**
     * Move Theme and Platform editor definitions out of frontend source.
     * Existing values are never overwritten.
     */
    private function seedApplicationSettings(): void
    {
        $options = [
            'mode' => [
                ['label' => 'Ikuti sistem', 'value' => 'system'],
                ['label' => 'Terang', 'value' => 'light'],
                ['label' => 'Gelap', 'value' => 'dark'],
            ],
            'color' => [
                ['label' => 'Biru (legacy)', 'value' => 'Blue_Theme', 'color' => '#2563eb'],
                ['label' => 'Biru', 'value' => 'blue', 'color' => '#2563eb'],
                ['label' => 'Indigo', 'value' => 'indigo', 'color' => '#4f46e5'],
                ['label' => 'Violet', 'value' => 'violet', 'color' => '#7c3aed'],
                ['label' => 'Emerald', 'value' => 'emerald', 'color' => '#059669'],
                ['label' => 'Teal', 'value' => 'teal', 'color' => '#0d9488'],
                ['label' => 'Amber', 'value' => 'amber', 'color' => '#d97706'],
                ['label' => 'Rose', 'value' => 'rose', 'color' => '#e11d48'],
                ['label' => 'Slate', 'value' => 'slate', 'color' => '#475569'],
            ],
            'density' => [
                ['label' => 'Nyaman', 'value' => 'comfortable'],
                ['label' => 'Ringkas', 'value' => 'compact'],
            ],
            'motion' => [
                ['label' => 'Aktif', 'value' => true],
                ['label' => 'Kurangi animasi', 'value' => false],
            ],
            'posStyle' => [
                ['label' => 'Modern', 'value' => 'modern'],
                ['label' => 'POS Jadul / Klasik', 'value' => 'classic'],
            ],
            'appSkin' => [
                ['label' => 'Default', 'value' => 'default', 'color' => '#2563eb'],
                ['label' => 'Sakura', 'value' => 'sakura', 'color' => '#ec4899'],
                ['label' => 'Ramadan', 'value' => 'ramadan', 'color' => '#0f766e'],
                ['label' => 'Neon', 'value' => 'neon', 'color' => '#a3e635'],
                ['label' => 'Natal', 'value' => 'natal', 'color' => '#b91c1c'],
                ['label' => 'Naruto', 'value' => 'naruto', 'color' => '#f97316'],
                ['label' => 'Terminal', 'value' => 'terminal', 'color' => '#22c55e'],
                ['label' => 'Blueprint', 'value' => 'blueprint', 'color' => '#38bdf8'],
                ['label' => 'Paper', 'value' => 'paper', 'color' => '#a16207'],
                ['label' => 'Windows 98', 'value' => 'win98', 'color' => '#008080'],
                ['label' => 'Windows 2000', 'value' => 'win2000', 'color' => '#316ac5'],
                ['label' => 'Linux', 'value' => 'linux', 'color' => '#d97706'],
                ['label' => 'Android', 'value' => 'android', 'color' => '#3ddc84'],
                ['label' => 'Retro Enterprise (Delphi Classic)', 'value' => 'retro-enterprise', 'color' => '#7c8794'],
            ],
        ];

        $runtimePolicy = json_encode([
            'enabledRuntimeIds' => ['web'],
            'defaultPrinterAdapterId' => 'browser',
            'disabledCapabilities' => [],
            'requiredCapabilities' => [],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $definitions = [
            ['Theme', 'mode', 'string', 'system', 'radio', 'Mode tampilan', $options['mode'], null],
            ['Theme', 'color', 'string', 'blue', 'radio', 'Warna utama', $options['color'], null],
            ['Theme', 'density', 'string', 'comfortable', 'select', 'Kepadatan tampilan', $options['density'], null],
            ['Theme', 'motion', 'boolean', '1', 'switch', 'Efek gerakan', $options['motion'], null],
            ['Theme', 'posStyle', 'string', 'modern', 'radio', 'Tampilan kasir (POS)', $options['posStyle'], null],
            ['Theme', 'appSkin', 'string', 'default', 'radio', 'Skin aplikasi', $options['appSkin'], null],
            ['Platform', 'runtimePolicy', 'json', $runtimePolicy, 'json', 'Kebijakan runtime dan capability', null, 12],
        ];

        foreach ($definitions as [
            $class, $key, $type, $default, $input, $label, $fieldOptions, $rows
        ]) {
            $existing = $this->db->table(self::TABLE)
                ->where('class', $class)
                ->where('key', $key)
                ->where('context', null)
                ->get()
                ->getRowArray();

            $metadata = [
                'type' => $type,
                'field_input' => $input,
                'field_label' => $label,
                'field_options' => $fieldOptions === null
                    ? null
                    : json_encode($fieldOptions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'field_rows' => $rows,
                'field_placeholder' => null,
                'field_multiple' => 0,
                'field_description' => null,
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($existing !== null) {
                $this->db->table(self::TABLE)
                    ->where('id', (int) $existing['id'])
                    ->update($metadata);
                continue;
            }

            $maxId = $this->db->table(self::TABLE)
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

            $now = date('Y-m-d H:i:s');
            $this->db->table(self::TABLE)->insert($metadata + [
                'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                'class' => $class,
                'key' => $key,
                'value' => $default,
                'context' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void

    {
        // Keep field metadata on rollback: it is user-managed configuration,
        // not disposable migration scaffolding.
    }
}
