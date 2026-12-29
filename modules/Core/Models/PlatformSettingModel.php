<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use CodeIgniter\Model;

/**
 * Platform-level settings stored in the primary cakra.settings table.
 *
 * The table is owned by the CodeIgniter Settings package. ACN only extends
 * it with optional presentation metadata; setting values remain compatible
 * with the package's class/key/context storage convention.
 */
final class PlatformSettingModel extends Model
{
    protected $DBGroup = 'default';
    protected $table = 'settings';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'class',
        'key',
        'value',
        'type',
        'context',
        'created_at',
        'updated_at',
        'field_input',
        'field_label',
        'field_options',
        'field_rows',
        'field_placeholder',
        'field_multiple',
        'field_description',
    ];

    /**
     * @param list<string> $keys
     * @return list<array<string,mixed>>
     */
    public function getGlobalRows(string $class, array $keys, bool $withMetadata = false): array
    {
        if ($keys === [] || !$this->db->tableExists($this->table)) {
            return [];
        }

        $columns = ['key', 'value', 'type'];
        if ($withMetadata && $this->db->fieldExists('field_input', $this->table)) {
            $columns = array_merge($columns, [
                'field_input',
                'field_label',
                'field_options',
                'field_rows',
                'field_placeholder',
                'field_multiple',
                'field_description',
            ]);
        }

        return $this->builder()
            ->select(implode(', ', $columns))
            ->where('class', $class)
            ->where('context', null)
            ->whereIn('key', $keys)
            ->get()
            ->getResultArray();
    }
}
