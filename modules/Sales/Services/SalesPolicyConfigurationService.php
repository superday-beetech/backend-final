<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Services\ConfigurationRegistry;
use Modules\Core\Services\ConfigurationResolver;
use Modules\Core\Services\OrganizationContextService;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Config\SalesPolicyConfiguration;

/**
 * Loads editable Sales policy values from platform settings and tenant overrides.
 * Database isolation, RBAC, reservation locks, and idempotency remain code-owned.
 */
final class SalesPolicyConfigurationService
{
    private BaseConnection $globalSettingsDb;

    public function __construct(
        private BaseConnection $apps,
        ?BaseConnection $globalSettingsDb = null
    ) {
        $this->globalSettingsDb = $globalSettingsDb ?? Database::connect();
    }

    public function resolveCurrent(?SalesPolicy $base = null): SalesPolicy
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        $organizationId = null;
        $unitId = null;

        if ($userId > 0) {
            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $organizationId = (int) ($context['organization']['id'] ?? 0) ?: null;
            $unitId = (int) ($context['unit']['id'] ?? 0) ?: null;
        }

        return $this->resolve($organizationId, $unitId, $base);
    }

    public function resolve(
        ?int $organizationId,
        ?int $unitId,
        ?SalesPolicy $base = null
    ): SalesPolicy {
        if ($organizationId !== null && $organizationId < 1) {
            throw new InvalidArgumentException('ID organisasi Sales tidak valid.');
        }
        if ($unitId !== null && ($unitId < 1 || $organizationId === null)) {
            throw new InvalidArgumentException('ID unit Sales memerlukan organisasi yang valid.');
        }

        $registry = SalesPolicyConfiguration::registry();
        $globalValues = $this->loadGlobalValues($registry);
        $organizationValues = $organizationId === null
            ? []
            : $this->loadTenantValues($organizationId, null, $registry);
        $unitValues = ($organizationId === null || $unitId === null)
            ? []
            : $this->loadTenantValues($organizationId, $unitId, $registry);

        $valuesByKey = [];
        foreach ($registry->all() as $settingName => $_definition) {
            $key = substr($settingName, strlen('sales.'));
            $scoped = [];

            if (array_key_exists($key, $globalValues)) {
                $scoped['global'] = $globalValues[$key];
            }
            if (array_key_exists($key, $organizationValues)) {
                $scoped['organization'] = $organizationValues[$key];
            }
            if (array_key_exists($key, $unitValues)) {
                $scoped['unit'] = $unitValues[$key];
            }

            $valuesByKey[$settingName] = $scoped;
        }

        $resolved = (new ConfigurationResolver($registry))->resolveAll($valuesByKey);
        $policy = $base ?? new SalesPolicy();

        $policy->maxItemDiscountPercent = (float) $resolved['sales.max_item_discount_percent'];
        $policy->maxHeaderDiscountPercent = (float) $resolved['sales.max_header_discount_percent'];
        $policy->taxMode = (string) $resolved['sales.tax_mode'];
        $policy->taxRatePercent = (float) $resolved['sales.tax_rate_percent'];
        $policy->saleDateMaxAgeHours = (int) $resolved['sales.sale_date_max_age_hours'];

        return $policy;
    }

    /**
     * @return array<string,mixed>
     */
    private function loadGlobalValues(ConfigurationRegistry $registry): array
    {
        if (!$this->globalSettingsDb->tableExists('settings')) {
            return [];
        }

        $keys = array_map(
            static fn (string $settingName): string => substr($settingName, strlen('sales.')),
            array_keys($registry->all())
        );

        $rows = $this->globalSettingsDb->table('settings')
            ->select('key, value')
            ->where('class', 'Sales')
            ->where('context', null)
            ->whereIn('key', $keys)
            ->get()
            ->getResultArray();

        $values = [];
        foreach ($rows as $row) {
            $settingName = 'sales.' . (string) ($row['key'] ?? '');
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $row['value'] ?? null,
                $definition['type']
            );
            $values[substr($settingName, strlen('sales.'))] =
                $registry->validateValue($settingName, $parsed);
        }

        return $values;
    }

    /**
     * Read exactly one tenant scope; no global rows are read from tbl_settings.
     *
     * @return array<string,mixed>
     */
    private function loadTenantValues(
        int $organizationId,
        ?int $unitId,
        ConfigurationRegistry $registry
    ): array {
        if (!$this->apps->tableExists('tbl_settings')) {
            return [];
        }

        $names = [];
        foreach ($registry->all() as $settingName => $definition) {
            if ($unitId !== null && $definition['scope'] !== 'unit') {
                continue;
            }
            $names[] = $settingName;
        }

        $builder = $this->apps->table('tbl_settings')
            ->select('name, value')
            ->where('organization_id', $organizationId)
            ->where('deleted', 0)
            ->whereIn('name', $names);

        $unitId === null
            ? $builder->where('unit_id', null)
            : $builder->where('unit_id', $unitId);

        $rows = $builder->get()->getResultArray();
        $values = [];

        foreach ($rows as $row) {
            $settingName = (string) ($row['name'] ?? '');
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $row['value'] ?? null,
                $definition['type']
            );
            $values[substr($settingName, strlen('sales.'))] =
                $registry->validateValue($settingName, $parsed);
        }

        return $values;
    }
}
