<?php

declare(strict_types=1);

namespace Modules\Procurement\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Services\ConfigurationRegistry;
use Modules\Core\Services\ConfigurationResolver;
use Modules\Procurement\Config\ProcurementPolicyConfiguration;

/** Resolves Procurement policy from platform settings and tenant overrides. */
final class ProcurementPolicyConfigurationService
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

    /** @return array{max_item_discount_percent:float,max_header_discount_percent:float} */
    public function resolve(int $organizationId, ?int $unitId): array
    {
        if ($organizationId < 1 || ($unitId !== null && $unitId < 1)) {
            throw new InvalidArgumentException('Konteks organisasi/unit Procurement tidak valid.');
        }

        $registry = ProcurementPolicyConfiguration::registry();
        $global = $this->loadGlobalValues($registry);
        $organization = $this->loadTenantValues($organizationId, null, $registry);
        $unit = $unitId === null ? [] : $this->loadTenantValues($organizationId, $unitId, $registry);
        $valuesByKey = [];

        foreach ($registry->all() as $key => $_definition) {
            $valuesByKey[$key] = [];
            $name = substr($key, strlen('procurement.'));
            if (array_key_exists($name, $global)) {
                $valuesByKey[$key]['global'] = $global[$name];
            }
            if (array_key_exists($name, $organization)) {
                $valuesByKey[$key]['organization'] = $organization[$name];
            }
            if (array_key_exists($name, $unit)) {
                $valuesByKey[$key]['unit'] = $unit[$name];
            }
        }

        $resolved = (new ConfigurationResolver($registry))->resolveAll($valuesByKey);

        return [
            'max_item_discount_percent' => (float) $resolved['procurement.max_item_discount_percent'],
            'max_header_discount_percent' => (float) $resolved['procurement.max_header_discount_percent'],
        ];
    }

    /** @return array{fields:array<int,array<string,mixed>>,values:array<string,array<string,float>>} */
    public function getConfiguration(int $organizationId, ?int $unitId): array
    {
        $global = $this->resolveGlobalOnly();
        $organization = $this->resolve($organizationId, null);
        $unit = $unitId === null ? $organization : $this->resolve($organizationId, $unitId);
        $registry = ProcurementPolicyConfiguration::registry();
        $metadata = $this->loadGlobalMetadata($registry);
        $fields = [];

        foreach ($registry->all() as $name => $definition) {
            $key = substr($name, strlen('procurement.'));
            $field = $metadata[$key] ?? [];
            $fields[] = [
                'name' => $name,
                'key' => $key,
                'type' => $definition['type'],
                'scope' => $definition['scope'],
                'input' => $field['field_input'] ?? 'number',
                'label' => $field['field_label'] ?? ucwords(str_replace('_', ' ', $key)),
                'description' => $field['field_description'] ?? ($definition['description'] ?? ''),
                'min' => $definition['min'] ?? null,
                'max' => $definition['max'] ?? null,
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

    /** @return array<string,float> */
    private function resolveGlobalOnly(): array
    {
        $registry = ProcurementPolicyConfiguration::registry();
        $global = $this->loadGlobalValues($registry);
        $values = [];
        foreach ($registry->all() as $name => $_definition) {
            $key = substr($name, strlen('procurement.'));
            $values[$name] = ['global' => $global[$key] ?? $_definition['default']];
        }
        $resolved = (new ConfigurationResolver($registry))->resolveAll($values);

        return [
            'max_item_discount_percent' => (float) $resolved['procurement.max_item_discount_percent'],
            'max_header_discount_percent' => (float) $resolved['procurement.max_header_discount_percent'],
        ];
    }

    /** @return array<string,mixed> */
    private function loadGlobalValues(ConfigurationRegistry $registry): array
    {
        if (!$this->globalSettingsDb->tableExists('settings')) {
            return [];
        }

        $keys = array_map(
            static fn (string $name): string => substr($name, strlen('procurement.')),
            array_keys($registry->all())
        );
        $rows = $this->globalSettingsDb->table('settings')
            ->select('key, value')
            ->where('class', 'Procurement')
            ->where('context', null)
            ->whereIn('key', $keys)
            ->get()
            ->getResultArray();

        $values = [];
        foreach ($rows as $row) {
            $name = 'procurement.' . (string) ($row['key'] ?? '');
            if (!$registry->has($name)) {
                continue;
            }
            $definition = $registry->get($name);
            $parsed = ConfigurationRegistry::parseValue($row['value'] ?? null, $definition['type']);
            $values[substr($name, strlen('procurement.'))] = $registry->validateValue($name, $parsed);
        }

        return $values;
    }

    /** @return array<string,mixed> */
    private function loadTenantValues(
        int $organizationId,
        ?int $unitId,
        ConfigurationRegistry $registry
    ): array {
        if (!$this->tenantSettingsDb->tableExists('tbl_settings')) {
            return [];
        }

        $names = array_keys($registry->all());
        $builder = $this->tenantSettingsDb->table('tbl_settings')
            ->select('name, value')
            ->where('organization_id', $organizationId)
            ->where('deleted', 0)
            ->whereIn('name', $names);

        $unitId === null
            ? $builder->where('unit_id', null)
            : $builder->where('unit_id', $unitId);

        $values = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $name = (string) ($row['name'] ?? '');
            if (!$registry->has($name)) {
                continue;
            }
            $definition = $registry->get($name);
            $parsed = ConfigurationRegistry::parseValue($row['value'] ?? null, $definition['type']);
            $values[substr($name, strlen('procurement.'))] = $registry->validateValue($name, $parsed);
        }

        return $values;
    }

    /** @return array<string,array<string,mixed>> */
    private function loadGlobalMetadata(ConfigurationRegistry $registry): array
    {
        if (
            !$this->globalSettingsDb->tableExists('settings')
            || !$this->globalSettingsDb->fieldExists('field_input', 'settings')
        ) {
            return [];
        }

        $keys = array_map(
            static fn (string $name): string => substr($name, strlen('procurement.')),
            array_keys($registry->all())
        );
        $rows = $this->globalSettingsDb->table('settings')
            ->select('key, field_input, field_label, field_description')
            ->where('class', 'Procurement')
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
}
