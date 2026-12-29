<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Models\OrganizationSettingModel;
use Modules\Core\Services\ConfigurationRegistry;
use Modules\Core\Services\ConfigurationResolver;
use Modules\Inventory\Config\InventoryPolicyConfiguration;

/**
 * Resolves inventory behavior from platform -> organization -> unit -> product.
 * Product overrides are read only after verifying product visibility.
 */
final class InventoryPolicyService
{
    private OrganizationSettingModel $settings;
    private BaseConnection $globalSettingsDb;

    public function __construct(
        private BaseConnection $apps,
        ?OrganizationSettingModel $settings = null,
        ?BaseConnection $globalSettingsDb = null
    ) {
        $this->settings = $settings ?? new OrganizationSettingModel();
        $this->globalSettingsDb = $globalSettingsDb ?? Database::connect();
    }

    /**
     * Return the editable policy metadata and effective values for each scope.
     *
     * @return array{fields: array<int,array<string,mixed>>, values: array<string,array<string,mixed>>}
     */
    public function getConfiguration(int $organizationId, ?int $unitId): array
    {
        $this->assertOrganization($organizationId);
        if ($unitId !== null && $unitId < 1) {
            throw new InvalidArgumentException('ID unit inventory tidak valid.');
        }
        $registry = InventoryPolicyConfiguration::registry();
        [$globalValues, $metadata] = $this->loadGlobalConfiguration($registry);
        $organizationValues = $this->loadTenantValues($organizationId, null, $registry);
        $unitValues = $this->loadTenantValues($organizationId, $unitId, $registry);

        $global = $this->resolveScopedValues($registry, $globalValues, [], []);
        $organization = $this->resolveScopedValues($registry, $globalValues, $organizationValues, []);
        $unit = $this->resolveScopedValues($registry, $globalValues, $organizationValues, $unitValues);
        $fields = [];

        foreach ($registry->all() as $settingName => $definition) {
            $key = substr($settingName, strlen('inventory.'));
            $field = $metadata[$key] ?? [];
            $options = $this->decodeOptions($field['field_options'] ?? null);

            if ($options === null) {
                $options = array_map(
                    static fn (mixed $value): array => [
                        'label' => is_bool($value) ? ($value ? 'Ya' : 'Tidak') : ucfirst((string) $value),
                        'value' => $value,
                    ],
                    $definition['options'] ?? []
                );
            }

            if ($definition['type'] === 'boolean' && $options === []) {
                $options = [
                    ['label' => 'Tidak', 'value' => false],
                    ['label' => 'Ya', 'value' => true],
                ];
            }

            $fields[] = [
                'name' => $settingName,
                'key' => $key,
                'type' => $definition['type'],
                'scope' => $definition['scope'],
                'input' => $field['field_input'] ?? ($definition['type'] === 'boolean' ? 'switch' : ($options !== [] ? 'select' : 'text')),
                'label' => $field['field_label'] ?? ucwords(str_replace('_', ' ', $key)),
                'description' => $field['field_description'] ?? ($definition['description'] ?? ''),
                'options' => $options,
                'default' => $definition['default'],
                'values' => [
                    'global' => $global[$key],
                    'organization' => $organization[$key],
                    'unit' => $unit[$key],
                ],
            ];
        }

        return [
            'fields' => $fields,
            'values' => [
                'global' => $global,
                'organization' => $organization,
                'unit' => $unit,
            ],
        ];
    }

    public function resolve(int $organizationId, int $unitId, int $productId): array
    {
        $this->assertTenant($organizationId, $unitId);

        if ($productId < 1) {
            throw new InvalidArgumentException('Konteks kebijakan inventory tidak valid.');
        }

        $product = $this->apps->table('products')
            ->select('id')
            ->where('id', $productId)
            ->groupStart()
                ->where('organization_id', $organizationId)
                ->orWhere('organization_id IS NULL', null, false)
            ->groupEnd()
            ->get()
            ->getRowArray();

        if ($product === null) {
            throw new InvalidArgumentException('Produk tidak ditemukan atau bukan milik organisasi aktif.');
        }

        $registry = InventoryPolicyConfiguration::registry();
        [$globalValues] = $this->loadGlobalConfiguration($registry);
        $organizationValues = $this->loadTenantValues($organizationId, null, $registry);
        $unitValues = $this->loadTenantValues($organizationId, $unitId, $registry);

        $policy = $this->resolveScopedValues(
            $registry,
            $globalValues,
            $organizationValues,
            $unitValues
        );

        $productSettings = $this->apps->table('product_inventory_settings')
            ->where('product_id', $productId)
            ->get()
            ->getRowArray();

        if ($productSettings !== null) {
            foreach (array_keys($policy) as $key) {
                if (!array_key_exists($key, $productSettings) || $productSettings[$key] === null) {
                    continue;
                }

                $settingName = 'inventory.' . $key;
                $definition = $registry->get($settingName);
                $parsed = ConfigurationRegistry::parseValue(
                    $productSettings[$key],
                    $definition['type']
                );
                $policy[$key] = $registry->validateValue($settingName, $parsed);
            }
        }

        if ($policy['requires_expiry'] && $policy['tracking_method'] === 'none') {
            throw new InvalidArgumentException('Produk yang mewajibkan expiry harus menggunakan tracking lot atau serial.');
        }
        if ($policy['issue_strategy'] === 'manual' && $policy['tracking_method'] === 'none') {
            throw new InvalidArgumentException('Strategi manual memerlukan tracking lot atau serial.');
        }
        if ($policy['issue_strategy'] === 'fefo' && $policy['tracking_method'] === 'none') {
            throw new InvalidArgumentException('Strategi FEFO memerlukan tracking lot/serial agar tanggal kedaluwarsa dapat ditentukan.');
        }

        return $policy;
    }

    /**
     * Apply the canonical Registry -> Resolver precedence to database values.
     *
     * @param array<string,mixed> $globalValues
     * @param array<string,mixed> $organizationValues
     * @param array<string,mixed> $unitValues
     * @return array<string,mixed>
     */
    private function resolveScopedValues(
        ConfigurationRegistry $registry,
        array $globalValues,
        array $organizationValues,
        array $unitValues
    ): array {
        $valuesByKey = [];

        foreach ($registry->all() as $settingName => $_definition) {
            $key = substr($settingName, strlen('inventory.'));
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
        $byShortKey = [];

        foreach ($resolved as $settingName => $value) {
            $byShortKey[substr($settingName, strlen('inventory.'))] = $value;
        }

        return $byShortKey;
    }

    private function assertOrganization(int $organizationId): void
    {
        if ($organizationId < 1) {
            throw new InvalidArgumentException('Konteks organisasi inventory tidak valid.');
        }
    }

    private function assertTenant(int $organizationId, int $unitId): void
    {
        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Konteks kebijakan inventory tidak valid.');
        }
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,array<string,mixed>>}
     */
    private function loadGlobalConfiguration(ConfigurationRegistry $registry): array
    {
        $keys = array_map(
            static fn (string $settingName): string => substr($settingName, strlen('inventory.')),
            array_keys($registry->all())
        );

        $columns = 'key, value';
        if ($this->globalSettingsDb->fieldExists('field_input', 'settings')) {
            $columns .= ', field_input, field_label, field_options, field_description';
        }

        $rows = $this->globalSettingsDb->table('settings')
            ->select($columns)
            ->where('class', 'Inventory')
            ->where('context', null)
            ->whereIn('key', $keys)
            ->get()
            ->getResultArray();

        $values = [];
        $metadata = [];

        foreach ($rows as $row) {
            $key = (string) ($row['key'] ?? '');
            $settingName = 'inventory.' . $key;
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $row['value'] ?? null,
                $definition['type']
            );
            $values[$key] = $registry->validateValue($settingName, $parsed);
            $metadata[$key] = $row;
        }

        return [$values, $metadata];
    }

    /**
     * Read only one tenant scope. Global defaults are never read from tbl_settings.
     *
     * @return array<string,mixed>
     */
    private function loadTenantValues(
        int $organizationId,
        ?int $unitId,
        ConfigurationRegistry $registry
    ): array {
        $names = [];
        foreach ($registry->all() as $settingName => $definition) {
            if ($unitId !== null && $definition['scope'] !== 'unit') {
                continue;
            }
            $names[] = $settingName;
        }

        if ($names === []) {
            return [];
        }

        $builder = $this->settings->builder()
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
            $values[substr($settingName, strlen('inventory.'))] =
                $registry->validateValue($settingName, $parsed);
        }

        return $values;
    }

    /**
     * @return array<int,array{label:string,value:mixed}>|null
     */
    private function decodeOptions(mixed $options): ?array
    {
        if (!is_string($options) || trim($options) === '') {
            return null;
        }

        try {
            $decoded = json_decode($options, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($decoded)) {
            return null;
        }

        $normalized = [];
        foreach ($decoded as $option) {
            if (
                !is_array($option)
                || !isset($option['label'])
                || !array_key_exists('value', $option)
                || !is_string($option['label'])
            ) {
                return null;
            }
            $normalized[] = [
                'label' => $option['label'],
                'value' => $option['value'],
            ];
        }

        return $normalized;
    }
}
