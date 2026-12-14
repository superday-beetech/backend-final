<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Support;

use InvalidArgumentException;
use Modules\Core\Services\OrganizationContextService;

class InventoryTenantContext
{
    private ?array $tenantContext = null;

    /**
     * Resolve the authenticated user's active organization and unit.
     * Operational inventory queries fail closed when no unit context exists.
     */
    public function current(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);

        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak terautentikasi.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException(
                'Konteks organisasi dan unit aktif wajib dipilih.'
            );
        }

        return $this->tenantContext = [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }
}
