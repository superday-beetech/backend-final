<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Support;

use Modules\Core\Services\OrganizationAccessPolicy;

final class InventoryTenantContext
{
    private ?array $tenantContext = null;

    /**
     * Resolve the active tenant using the shared Core policy.
     * Inventory operations require an explicit active unit and fail closed.
     *
     * @return array{organization_id:int,organization_unit_id:int}
     */
    public function current(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $context = service('organizationAccessPolicy')
            ->requireCurrentContext(true);

        return $this->tenantContext = [
            'organization_id' => (int) $context['organization']['id'],
            'organization_unit_id' => (int) $context['unit']['id'],
        ];
    }
}
