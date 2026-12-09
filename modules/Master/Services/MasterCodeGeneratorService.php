<?php

declare(strict_types=1);

namespace Modules\Master\Services;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use RuntimeException;

/**
 * Generates human-readable identifiers for Master data.
 *
 * This service is intentionally separate from document numbering. It uses
 * persistent, entity-specific counters and never depends on document dates.
 */
final class MasterCodeGeneratorService
{
    private const ENTITIES = [
        'supplier' => [
            'table' => 'suppliers',
            'column' => 'code',
            'prefix' => 'SUP',
            'organization_scoped' => true,
        ],
        'customer' => [
            'table' => 'customers',
            'column' => 'code',
            'prefix' => 'CUS',
            'organization_scoped' => false,
        ],
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect('apps');
    }


    /**
     * Return the next candidate code without creating or updating a counter.
     * Opening a create form must never consume a sequence number.
     */
    public function previewCode(string $entity, ?int $organizationId = null): string
    {
        $config = $this->entityConfig($entity);
        $counterOrganizationId = !empty($config['organization_scoped'])
            ? (int) ($organizationId ?? 0)
            : 0;

        if (!empty($config['organization_scoped']) && $counterOrganizationId < 1) {
            throw new DomainException('Konteks organisasi wajib untuk kode supplier.');
        }

        $counter = $this->db->table('master_code_counters')
            ->select('last_number')
            ->where('entity_type', $entity)
            ->where('organization_id', $counterOrganizationId)
            ->get()
            ->getRowArray();

        $offset = strlen($config['prefix']) + 2;
        $pattern = '^' . $config['prefix'] . '-[0-9]+
     *
     * Allocation is serialized by a row lock. A cancelled form may leave a
     * gap, which is intentional: identifiers are never recycled.
     */
    public function nextCode(string $entity, ?int $organizationId = null): string
    {
        $config = $this->entityConfig($entity);
        $this->db->transBegin();

        try {
            $now = date('Y-m-d H:i:s');

            $counterOrganizationId = !empty($config['organization_scoped'])
                ? (int) ($organizationId ?? 0)
                : 0;

            if (!empty($config['organization_scoped']) && $counterOrganizationId < 1) {
                throw new DomainException('Konteks organisasi wajib untuk kode supplier.');
            }

            $this->db->query(
                'INSERT IGNORE INTO master_code_counters
                    (entity_type, organization_id, last_number, created_at, updated_at)
                 VALUES (?, ?, 0, ?, ?)',
                [$entity, $counterOrganizationId, $now, $now]
            );

            $counter = $this->db->query(
                'SELECT last_number
                   FROM master_code_counters
                  WHERE entity_type = ? AND organization_id = ?
                  FOR UPDATE',
                [$entity, $counterOrganizationId]
            )->getRowArray();

            if (!$counter) {
                throw new RuntimeException('Counter kode master tidak dapat dikunci.');
            }

            $offset = strlen($config['prefix']) + 2;
            $pattern = '^' . $config['prefix'] . '-[0-9]+$';

            $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $config['column'] . ', ' . $offset . ') AS UNSIGNED)), 0) AS max_number
                      FROM ' . $config['table'] . '
                     WHERE ' . $config['column'] . ' REGEXP ?';
            $bindings = [$pattern];

            if (!empty($config['organization_scoped'])) {
                $sql .= ' AND organization_id = ?';
                $bindings[] = $counterOrganizationId;
            }

            $maxRow = $this->db->query($sql, $bindings)->getRowArray();

            $lastNumber = max(
                (int) ($counter['last_number'] ?? 0),
                (int) ($maxRow['max_number'] ?? 0)
            );
            $nextNumber = $lastNumber + 1;

            $this->db->table('master_code_counters')
                ->where('entity_type', $entity)
                ->where('organization_id', $counterOrganizationId)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => $now,
                ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Gagal menyimpan counter kode master.');
            }

            $this->db->transCommit();

            return sprintf('%s-%05d', $config['prefix'], $nextNumber);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Check manual code against the same visibility scope used by the
     * corresponding master endpoint.
     */
    public function isAvailable(
        string $entity,
        string $code,
        ?int $organizationId = null,
        ?int $ignoreId = null
    ): bool {
        $config = $this->entityConfig($entity);
        $builder = $this->db->table($config['table'])
            ->where($config['column'], strtoupper(trim($code)));

        if (!empty($config['organization_scoped'])) {
            if (($organizationId ?? 0) < 1) {
                throw new DomainException('Konteks organisasi wajib untuk kode supplier.');
            }

            $builder->where('organization_id', $organizationId);
        }

        if ($ignoreId !== null && $ignoreId > 0) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() === 0;
    }

    private function entityConfig(string $entity): array
    {
        if (!isset(self::ENTITIES[$entity])) {
            throw new DomainException('Jenis kode master tidak didukung.');
        }

        return self::ENTITIES[$entity];
    }
}
;

        $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $config['column'] . ', ' . $offset . ') AS UNSIGNED)), 0) AS max_number
                  FROM ' . $config['table'] . '
                 WHERE ' . $config['column'] . ' REGEXP ?';
        $bindings = [$pattern];

        if (!empty($config['organization_scoped'])) {
            $sql .= ' AND organization_id = ?';
            $bindings[] = $counterOrganizationId;
        }

        $maxRow = $this->db->query($sql, $bindings)->getRowArray();
        $lastNumber = max(
            (int) ($counter['last_number'] ?? 0),
            (int) ($maxRow['max_number'] ?? 0)
        );

        return sprintf('%s-%05d', $config['prefix'], $lastNumber + 1);
    }

    /**
     * Allocate and return the next code, e.g. SUP-00101.
     *
     * Allocation is serialized by a row lock. A cancelled form may leave a
     * gap, which is intentional: identifiers are never recycled.
     */
    public function nextCode(string $entity, ?int $organizationId = null): string
    {
        $config = $this->entityConfig($entity);
        $this->db->transBegin();

        try {
            $now = date('Y-m-d H:i:s');

            $counterOrganizationId = !empty($config['organization_scoped'])
                ? (int) ($organizationId ?? 0)
                : 0;

            if (!empty($config['organization_scoped']) && $counterOrganizationId < 1) {
                throw new DomainException('Konteks organisasi wajib untuk kode supplier.');
            }

            $this->db->query(
                'INSERT IGNORE INTO master_code_counters
                    (entity_type, organization_id, last_number, created_at, updated_at)
                 VALUES (?, ?, 0, ?, ?)',
                [$entity, $counterOrganizationId, $now, $now]
            );

            $counter = $this->db->query(
                'SELECT last_number
                   FROM master_code_counters
                  WHERE entity_type = ? AND organization_id = ?
                  FOR UPDATE',
                [$entity, $counterOrganizationId]
            )->getRowArray();

            if (!$counter) {
                throw new RuntimeException('Counter kode master tidak dapat dikunci.');
            }

            $offset = strlen($config['prefix']) + 2;
            $pattern = '^' . $config['prefix'] . '-[0-9]+$';

            $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $config['column'] . ', ' . $offset . ') AS UNSIGNED)), 0) AS max_number
                      FROM ' . $config['table'] . '
                     WHERE ' . $config['column'] . ' REGEXP ?';
            $bindings = [$pattern];

            if (!empty($config['organization_scoped'])) {
                $sql .= ' AND organization_id = ?';
                $bindings[] = $counterOrganizationId;
            }

            $maxRow = $this->db->query($sql, $bindings)->getRowArray();

            $lastNumber = max(
                (int) ($counter['last_number'] ?? 0),
                (int) ($maxRow['max_number'] ?? 0)
            );
            $nextNumber = $lastNumber + 1;

            $this->db->table('master_code_counters')
                ->where('entity_type', $entity)
                ->where('organization_id', $counterOrganizationId)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => $now,
                ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Gagal menyimpan counter kode master.');
            }

            $this->db->transCommit();

            return sprintf('%s-%05d', $config['prefix'], $nextNumber);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Check manual code against the same visibility scope used by the
     * corresponding master endpoint.
     */
    public function isAvailable(
        string $entity,
        string $code,
        ?int $organizationId = null,
        ?int $ignoreId = null
    ): bool {
        $config = $this->entityConfig($entity);
        $builder = $this->db->table($config['table'])
            ->where($config['column'], strtoupper(trim($code)));

        if (!empty($config['organization_scoped'])) {
            if (($organizationId ?? 0) < 1) {
                throw new DomainException('Konteks organisasi wajib untuk kode supplier.');
            }

            $builder->where('organization_id', $organizationId);
        }

        if ($ignoreId !== null && $ignoreId > 0) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() === 0;
    }

    private function entityConfig(string $entity): array
    {
        if (!isset(self::ENTITIES[$entity])) {
            throw new DomainException('Jenis kode master tidak didukung.');
        }

        return self::ENTITIES[$entity];
    }
}
