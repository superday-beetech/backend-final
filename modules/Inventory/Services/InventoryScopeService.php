<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;

/**
 * Applies the shared-or-unit-owned scope used by product batch records.
 */
final class InventoryScopeService
{
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * Restrict a query builder to batches owned by the organization and either
     * shared across its units or explicitly owned by the active unit.
     *
     * @param object $builder CodeIgniter query builder.
     */
    public function applyBatchScope(
        object $builder,
        string $alias,
        int $organizationId,
        int $unitId
    ): void {
        $this->assertAlias($alias);

        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Konteks organisasi/unit batch tidak valid.');
        }

        $builder
            ->where($alias . '.organization_id', $organizationId)
            ->groupStart()
                ->where($alias . '.organization_unit_id', null)
                ->orWhere($alias . '.organization_unit_id', $unitId)
            ->groupEnd();
    }

    /**
     * SQL predicate equivalent to applyBatchScope's unit ownership rule.
     * The unit ID is validated as an integer before interpolation.
     */
    public function batchScopeSql(string $alias, int $unitId): string
    {
        $this->assertAlias($alias);

        if ($unitId < 1) {
            throw new InvalidArgumentException('Unit batch tidak valid.');
        }

        return '(' . $alias . '.organization_unit_id IS NULL OR '
            . $alias . '.organization_unit_id = ' . $unitId . ')';
    }

    private function assertAlias(string $alias): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Alias tabel batch tidak valid.');
        }
    }
}
