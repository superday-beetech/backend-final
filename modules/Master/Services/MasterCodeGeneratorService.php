<?php

declare(strict_types=1);

namespace Modules\Master\Services;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use RuntimeException;
use Throwable;

final class MasterCodeGeneratorService
{
    private const ENTITIES = [
        'supplier' => ['table' => 'suppliers', 'prefix' => 'SUP', 'organization_scoped' => true],
        'customer' => ['table' => 'customers', 'prefix' => 'CUS', 'organization_scoped' => false],
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect('apps');
    }

    public function previewCode(string $entity, int $organizationId, string $organizationCode): string
    {
        return $this->formatCode($entity, $organizationId, $organizationCode, false);
    }

    public function nextCode(string $entity, int $organizationId, string $organizationCode): string
    {
        return $this->formatCode($entity, $organizationId, $organizationCode, true);
    }

    private function formatCode(string $entity, int $organizationId, string $organizationCode, bool $allocate): string
    {
        $config = $this->entityConfig($entity);
        $organizationCode = $this->normalizeOrganizationCode($organizationCode);

        if ($organizationId < 1) {
            throw new DomainException('Konteks organisasi wajib untuk kode master.');
        }

        if ($allocate && !$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi generator kode master.');
        }

        try {
            $counterOrganizationId = $organizationId;
            $counter = null;

            if ($allocate) {
                $now = date('Y-m-d H:i:s');
                $this->db->query(
                    'INSERT IGNORE INTO master_code_counters
                        (entity_type, organization_id, last_number, created_at, updated_at)
                     VALUES (?, ?, 0, ?, ?)',
                    [$entity, $counterOrganizationId, $now, $now]
                );
                $counter = $this->db->query(
                    'SELECT last_number FROM master_code_counters
                     WHERE entity_type = ? AND organization_id = ? FOR UPDATE',
                    [$entity, $counterOrganizationId]
                )->getRowArray();

                if (!$counter) {
                    throw new RuntimeException('Counter kode master tidak dapat dikunci.');
                }
            } else {
                $counter = $this->db->table('master_code_counters')
                    ->select('last_number')
                    ->where('entity_type', $entity)
                    ->where('organization_id', $counterOrganizationId)
                    ->get()->getRowArray();
            }

            $prefix = $config['prefix'] . '-' . $organizationCode . '-';
            $offset = strlen($prefix) + 1;
            $pattern = '^' . $prefix . '[0-9]+$';
            $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(code, ' . $offset . ') AS UNSIGNED)), 0) AS max_number
                    FROM ' . $config['table'] . ' WHERE code REGEXP ?';
            $bindings = [$pattern];

            if ($config['organization_scoped']) {
                $sql .= ' AND organization_id = ?';
                $bindings[] = $organizationId;
            }

            $maxRow = $this->db->query($sql, $bindings)->getRowArray();
            $lastNumber = max((int) ($counter['last_number'] ?? 0), (int) ($maxRow['max_number'] ?? 0));
            $nextNumber = $lastNumber + 1;

            if ($allocate) {
                $this->db->table('master_code_counters')
                    ->where('entity_type', $entity)
                    ->where('organization_id', $counterOrganizationId)
                    ->update(['last_number' => $nextNumber, 'updated_at' => date('Y-m-d H:i:s')]);

                if ($this->db->transStatus() === false) {
                    throw new RuntimeException('Gagal menyimpan counter kode master.');
                }
                $this->db->transCommit();
            }

            return sprintf('%s%s%05d', $prefix, '', $nextNumber);
        } catch (Throwable $e) {
            if ($allocate) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function isAvailable(string $entity, string $code, ?int $organizationId = null, ?int $ignoreId = null): bool
    {
        $config = $this->entityConfig($entity);
        $builder = $this->db->table($config['table'])->where('code', strtoupper(trim($code)));

        if ($config['organization_scoped']) {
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

    private function normalizeOrganizationCode(string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '' || strlen($code) > 20 || preg_match('/^[A-Z0-9_-]+$/', $code) !== 1) {
            throw new DomainException('Kode organisasi tidak valid untuk kode master.');
        }
        return $code;
    }

    private function entityConfig(string $entity): array
    {
        if (!isset(self::ENTITIES[$entity])) {
            throw new DomainException('Jenis kode master tidak didukung.');
        }
        return self::ENTITIES[$entity];
    }
}
