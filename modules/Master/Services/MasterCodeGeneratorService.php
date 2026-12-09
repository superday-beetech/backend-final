<?php

declare(strict_types=1);

namespace Modules\\Master\\Services;

use CodeIgniter\\Database\\BaseConnection;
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
        ],
        'customer' => [
            'table' => 'customers',
            'column' => 'code',
            'prefix' => 'CUS',
        ],
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect('apps');
    }

    /**
     * Allocate and return the next code, e.g. SUP-00101.
     *
     * Allocation is serialized by a row lock. A cancelled form may leave a
     * gap, which is intentional: identifiers are never recycled.
     */
    public function nextCode(string $entity): string
    {
        $config = $this->entityConfig($entity);
        $this->db->transBegin();

        try {
            $now = date('Y-m-d H:i:s');

            $this->db->query(
                'INSERT IGNORE INTO master_code_counters
                    (entity_type, last_number, created_at, updated_at)
                 VALUES (?, 0, ?, ?)',
                [$entity, $now, $now]
            );

            $counter = $this->db->query(
                'SELECT last_number
                   FROM master_code_counters
                  WHERE entity_type = ?
                  FOR UPDATE',
                [$entity]
            )->getRowArray();

            if (!$counter) {
                throw new RuntimeException('Counter kode master tidak dapat dikunci.');
            }

            $offset = strlen($config['prefix']) + 2;
            $pattern = '^' . $config['prefix'] . '-[0-9]+$';

            $maxRow = $this->db->query(
                'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $config['column'] . ', ' . $offset . ') AS UNSIGNED)), 0) AS max_number
                   FROM ' . $config['table'] . '
                  WHERE ' . $config['column'] . ' REGEXP ?',
                [$pattern]
            )->getRowArray();

            $lastNumber = max(
                (int) ($counter['last_number'] ?? 0),
                (int) ($maxRow['max_number'] ?? 0)
            );
            $nextNumber = $lastNumber + 1;

            $this->db->table('master_code_counters')
                ->where('entity_type', $entity)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => $now,
                ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Gagal menyimpan counter kode master.');
            }

            $this->db->transCommit();

            return sprintf('%s-%05d', $config['prefix'], $nextNumber);
        } catch (\\Throwable $e) {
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

        if ($entity === 'customer') {
            $builder->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId ?? 0)
                ->groupEnd();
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
