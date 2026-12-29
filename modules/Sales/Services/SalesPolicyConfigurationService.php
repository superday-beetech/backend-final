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
    private BaseConnection $tenantSettingsDb;

    public function __construct(
        BaseConnection $apps,
        ?BaseConnection $globalSettingsDb = null,
        ?BaseConnection $tenantSettingsDb = null
    ) {
        // $apps remains in the constructor for backward compatibility with existing service factories.
        $this->globalSettingsDb = $globalSettingsDb ?? Database::connect();
        $this->tenantSettingsDb = $tenantSettingsDb ?? Database::connect();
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

    /**
     * @return array{fields:array<int,array<string,mixed>>,values:array<string,array<string,mixed>>}
     */
    public function getConfiguration(?int $organizationId, ?int $unitId): array
    {
        $globalPolicy = $this->policyValues($this->resolve(null, null));
        $organizationPolicy = $organizationId === null
            ? $globalPolicy
            : $this->policyValues($this->resolve($organizationId, null));
        $unitPolicy = ($organizationId === null || $unitId === null)
            ? $organizationPolicy
            : $this->policyValues($this->resolve($organizationId, $unitId));

        $registry = SalesPolicyConfiguration::registry();
        $metadata = $this->loadGlobalMetadata($registry);
        $fields = [];

        foreach ($registry->all() as $settingName => $definition) {
            $key = substr($settingName, strlen('sales.'));
            $field = $metadata[$key] ?? [];
            $options = [];

            if (is_string($field['field_options'] ?? null) && trim($field['field_options']) !== '') {
                try {
                    $decoded = json_decode($field['field_options'], true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($decoded)) {
                        foreach ($decoded as $option) {
                            if (
                                is_array($option)
                                && isset($option['label'])
                                && array_key_exists('value', $option)
                                && is_string($option['label'])
                            ) {
                                $options[] = [
                                    'label' => $option['label'],
                                    'value' => $option['value'],
                                ];
                            }
                        }
                    }
                } catch (\JsonException) {
                    log_message('warning', '[Sales Policy] Invalid field_options JSON for {key}.', ['key' => $key]);
                }
            }

            if ($options === []) {
                $options = array_map(
                    static fn (mixed $value): array => [
                        'label' => ucfirst((string) $value),
                        'value' => $value,
                    ],
                    $definition['options'] ?? []
                );
            }

            $input = $field['field_input'] ?? null;
            if (!is_string($input) || trim($input) === '') {
                $input = !empty($definition['options']) ? 'select' : 'number';
            }

            $fields[] = [
                'name' => $settingName,
                'key' => $key,
                'type' => $definition['type'],
                'scope' => $definition['scope'],
                'input' => $input,
                'label' => $field['field_label'] ?? ucwords(str_replace('_', ' ', $key)),
                'description' => $field['field_description'] ?? ($definition['description'] ?? ''),
                'options' => $options,
                'min' => $definition['min'] ?? null,
                'max' => $definition['max'] ?? null,
                'default' => $definition['default'],
                'values' => [
                    'global' => $globalPolicy[$key],
                    'organization' => $organizationPolicy[$key],
                    'unit' => $unitPolicy[$key],
                ],
            ];
        }

        return [
            'fields' => $fields,
            'values' => [
                'global' => $globalPolicy,
                'organization' => $organizationPolicy,
                'unit' => $unitPolicy,
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function policyValues(SalesPolicy $policy): array
    {
        return [
            'price_mode' => $policy->priceMode,
            'max_item_discount_percent' => $policy->maxItemDiscountPercent,
            'max_header_discount_percent' => $policy->maxHeaderDiscountPercent,
            'tax_mode' => $policy->taxMode,
            'tax_rate_percent' => $policy->taxRatePercent,
            'sale_date_max_age_hours' => $policy->saleDateMaxAgeHours,
        ];
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function loadGlobalMetadata(ConfigurationRegistry $registry): array
    {
        if (
            !$this->globalSettingsDb->tableExists('settings')
            || !$this->globalSettingsDb->fieldExists('field_input', 'settings')
        ) {
            return [];
        }

        $keys = array_map(
            static fn (string $settingName): string => substr($settingName, strlen('sales.')),
            array_keys($registry->all())
        );
        $rows = $this->globalSettingsDb->table('settings')
            ->select('key, field_input, field_label, field_options, field_description')
            ->where('class', 'Sales')
            ->where('context', null)
            ->whereIn('key', $keys)
            ->get()
            ->getResultArray();

        $metadata = [];
        foreach ($rows as $row) {
            $metadata[(string) $row['key']] = $row;
        }

        return $metadata;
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

        $policy->priceMode = (string) $resolved['sales.price_mode'];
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
        if (!$this->tenantSettingsDb->tableExists('tbl_settings')) {
            return [];
        }

        $names = [];
        foreach ($registry->all() as $settingName => $definition) {
            if ($unitId !== null && $definition['scope'] !== 'unit') {
                continue;
            }
            $names[] = $settingName;
        }

        $builder = $this->tenantSettingsDb->table('tbl_settings')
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
