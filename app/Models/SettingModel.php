<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    /** Custom organization settings share the primary cakra database. */
    protected $DBGroup = 'default';

    protected $table          = 'tbl_settings';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields  = [
        'name',
        'organization_id',
        'unit_id',
        'input_type',
        'options',
        'is_type',
        'show_editor',
        'label',
        'value',
        'class',
        'help_text',
        'validation',
        'sort_order',
        'created_at',
        'updated_at',
        'updated_by',
        'type',
        'deleted',
    ];
    protected $useTimestamps = false;

    /**
     * Ambil setting aktif dengan urutan prioritas:
     * unit spesifik -> organization spesifik -> global (NULL / NULL).
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveSettings(
        ?string $type = null,
        ?int $organizationId = null,
        ?int $unitId = null
    ): array {
        $builder = $this->builder();
        $builder->where('deleted', 0);

        if ($type !== null && $type !== '') {
            $builder->where('type', $type);
        }

        $builder->groupStart();

        // 1. Global fallback (organization_id NULL, unit_id NULL)
        $builder->groupStart()
            ->where('organization_id IS NULL', null, false)
            ->where('unit_id IS NULL', null, false)
            ->groupEnd();

        // 2. Organization fallback (organization_id cocok, unit_id NULL)
        if ($organizationId !== null) {
            $builder->orGroupStart()
                ->where('organization_id', $organizationId)
                ->where('unit_id IS NULL', null, false)
                ->groupEnd();
        }

        // 3. Unit override (organization_id cocok, unit_id cocok)
        if ($organizationId !== null && $unitId !== null) {
            $builder->orGroupStart()
                ->where('organization_id', $organizationId)
                ->where('unit_id', $unitId)
                ->groupEnd();
        }

        $builder->groupEnd();

        $rows = $builder
            ->orderBy(
                'CASE WHEN organization_id IS NULL AND unit_id IS NULL THEN 1 WHEN unit_id IS NULL THEN 2 ELSE 3 END',
                'ASC',
                false
            )
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $resolved = [];
        foreach ($rows as $row) {
            $resolved[(string) $row['name']] = $row;
        }

        return array_values($resolved);
    }

    public function setValue(
        string $name,
        mixed $value,
        ?int $organizationId = null,
        ?int $unitId = null,
        ?int $updatedBy = null
    ): bool {
        $builder = $this->builder();
        $builder->where('name', $name)->where('deleted', 0);

        $organizationId === null
            ? $builder->where('organization_id IS NULL', null, false)
            : $builder->where('organization_id', $organizationId);

        $unitId === null
            ? $builder->where('unit_id IS NULL', null, false)
            : $builder->where('unit_id', $unitId);

        $existing = $builder->get()->getRowArray();

        if (is_array($value) || is_object($value)) {
            $serializedValue = json_encode(
                $value,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );
        } elseif (is_bool($value)) {
            $serializedValue = $value ? '1' : '0';
        } elseif (is_scalar($value) || $value === null) {
            $serializedValue = (string) ($value ?? '');
        } else {
            throw new \InvalidArgumentException('Tipe nilai setting tidak didukung.');
        }

        $now = date('Y-m-d H:i:s');

        if ($existing) {
            return (bool) $this->update($existing['id'], [
                'value'      => $serializedValue,
                'updated_at' => $now,
                'updated_by' => $updatedBy,
            ]);
        }

        return (bool) $this->insert([
            'name'            => $name,
            'organization_id' => $organizationId,
            'unit_id'         => $unitId,
            'input_type'      => 'input',
            'label'           => $name,
            'value'           => $serializedValue,
            'class'           => '',
            'validation'      => '',
            'sort_order'      => 0,
            'created_at'      => $now,
            'updated_at'      => $now,
            'updated_by'      => $updatedBy,
            'type'            => 'general',
            'deleted'         => 0,
        ]);
    }
}
