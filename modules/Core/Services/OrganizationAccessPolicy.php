<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use InvalidArgumentException;
use Modules\Core\Contracts\OrganizationContextInterface;
use Modules\Core\Exceptions\OrganizationAccessDeniedException;

/**
 * Shared tenant-context enforcement. RBAC permission checks remain separate.
 */
final class OrganizationAccessPolicy
{
    public function __construct(
        private ?OrganizationContextInterface $contexts = null
    ) {
    }

    /** @return array<string, mixed> */
    public function requireCurrentContext(bool $requireUnit = false, ?int $expectedUserId = null): array
    {
        $user = service('authResolver')->getAuthenticatedUser();
        $userId = (int) ($user?->id ?? 0);

        if ($userId < 1 || ($expectedUserId !== null && $expectedUserId !== $userId)) {
            throw new OrganizationAccessDeniedException('Autentikasi diperlukan.');
        }

        $context = ($this->contexts ?? service('organizationContext'))
            ->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || ($requireUnit && $unitId < 1)) {
            throw new OrganizationAccessDeniedException(
                $requireUnit
                    ? 'Konteks organisasi dan unit aktif wajib dipilih.'
                    : 'Konteks organisasi aktif wajib dipilih.'
            );
        }

        return $context;
    }

    public function assertOrganization(array $context, int $organizationId): void
    {
        if (
            $organizationId < 1
            || (int) ($context['organization']['id'] ?? 0) !== $organizationId
        ) {
            throw new OrganizationAccessDeniedException(
                'Organisasi request tidak sesuai dengan membership aktif.'
            );
        }
    }

    public function assertUnit(array $context, int $unitId): void
    {
        if ($unitId < 1) {
            throw new OrganizationAccessDeniedException('Unit request tidak valid.');
        }

        $allowed = false;
        foreach (($context['available_units'] ?? []) as $unit) {
            if ((int) ($unit['id'] ?? 0) === $unitId) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed || (int) ($context['unit']['id'] ?? 0) !== $unitId) {
            throw new OrganizationAccessDeniedException(
                'Unit request tidak sesuai dengan membership atau konteks aktif.'
            );
        }
    }

    public function applyOrganizationScope(
        object $builder,
        string $alias,
        int $organizationId
    ): void {
        $this->assertAlias($alias);

        if ($organizationId < 1) {
            throw new InvalidArgumentException('Organization ID tidak valid.');
        }

        $builder->where($alias . '.organization_id', $organizationId);
    }

    /**
     * Strict unit ownership is the default. Shared rows are included only
     * when a caller explicitly opts in for a shared master/reference dataset.
     */
    public function applyUnitScope(
        object $builder,
        string $alias,
        int $organizationId,
        int $unitId,
        bool $includeShared = false
    ): void {
        $this->assertAlias($alias);

        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Organization/unit scope tidak valid.');
        }

        $builder->where($alias . '.organization_id', $organizationId);

        if ($includeShared) {
            $builder->groupStart()
                ->where($alias . '.organization_unit_id', null)
                ->orWhere($alias . '.organization_unit_id', $unitId)
                ->groupEnd();

            return;
        }

        $builder->where($alias . '.organization_unit_id', $unitId);
    }

    private function assertAlias(string $alias): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Alias tabel tenant tidak valid.');
        }
    }
}
