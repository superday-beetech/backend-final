<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Models\OrganizationSettingModel;
use Modules\Core\Models\PlatformSettingModel;

/**
 * Shared persistence adapter for platform defaults and ACN organization/unit
 * overrides. It intentionally uses the existing settings and tbl_settings
 * tables in the same primary cakra database.
 */
final class ConfigurationStorageAdapter
{
    public function __construct(
        private readonly PlatformSettingModel $platform,
        private readonly OrganizationSettingModel $organization
    ) {
    }

    /** @return array<string,mixed> Values keyed by the suffix after $prefix. */
    public function loadGlobalValues(
        string $class,
        string $prefix,
        ConfigurationRegistry $registry
    ): array {
        $keys = $this->keysForPrefix($prefix, $registry);
        $rows = $this->platform->getGlobalRows($class, $keys);
        $values = [];

        foreach ($rows as $row) {
            $settingName = $prefix . (string) ($row['key'] ?? '');
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $row['value'] ?? null,
                $definition['type']
            );
            $values[substr($settingName, strlen($prefix))] =
                $registry->validateValue($settingName, $parsed);
        }

        return $values;
    }

    /** @return array<string,array<string,mixed>> Metadata keyed by suffix. */
    public function loadGlobalMetadata(
        string $class,
        string $prefix,
        ConfigurationRegistry $registry
    ): array {
        $keys = $this->keysForPrefix($prefix, $registry);
        $rows = $this->platform->getGlobalRows($class, $keys, true);
        $metadata = [];

        foreach ($rows as $row) {
            $metadata[(string) ($row['key'] ?? '')] = $row;
        }

        return $metadata;
    }

    /** @return array<string,mixed> Values keyed by the suffix after $prefix. */
    public function loadTenantValues(
        int $organizationId,
        ?int $unitId,
        string $prefix,
        ConfigurationRegistry $registry
    ): array {
        if ($organizationId < 1 || ($unitId !== null && $unitId < 1)) {
            return [];
        }

        $names = [];
        foreach ($registry->all() as $settingName => $definition) {
            if (!str_starts_with($settingName, $prefix)) {
                continue;
            }
            if ($unitId !== null && $definition['scope'] !== 'unit') {
                continue;
            }
            $names[] = $settingName;
        }

        if ($names === []) {
            return [];
        }

        $builder = $this->organization->builder()
            ->select('name, value')
            ->where('organization_id', $organizationId)
            ->where('deleted', 0)
            ->whereIn('name', $names);

        $unitId === null
            ? $builder->where('unit_id', null)
            : $builder->where('unit_id', $unitId);

        $values = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $settingName = (string) ($row['name'] ?? '');
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $row['value'] ?? null,
                $definition['type']
            );
            $values[substr($settingName, strlen($prefix))] =
                $registry->validateValue($settingName, $parsed);
        }

        return $values;
    }

    /** @return list<string> */
    private function keysForPrefix(string $prefix, ConfigurationRegistry $registry): array
    {
        $keys = [];
        foreach (array_keys($registry->all()) as $settingName) {
            if (str_starts_with($settingName, $prefix)) {
                $keys[] = substr($settingName, strlen($prefix));
            }
        }

        return $keys;
    }
}
