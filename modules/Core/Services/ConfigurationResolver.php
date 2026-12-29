<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use InvalidArgumentException;

/**
 * Resolves registered configuration values without coupling policy to storage.
 *
 * Storage adapters are responsible for reading the global and tenant stores.
 * This class applies the canonical override order and validates the result.
 */
final class ConfigurationResolver
{
    public function __construct(
        private readonly ConfigurationRegistry $registry
    ) {
    }

    /**
     * @param array{global?: mixed, organization?: mixed, unit?: mixed} $values
     */
    public function resolve(string $key, array $values): mixed
    {
        $definition = $this->registry->get($key);
        $scope = $definition['scope'];

        $priority = match ($scope) {
            'global' => ['global'],
            'organization' => ['organization', 'global'],
            'unit' => ['unit', 'organization', 'global'],
            default => throw new InvalidArgumentException('Scope konfigurasi tidak didukung.'),
        };

        foreach ($priority as $candidate) {
            if (array_key_exists($candidate, $values)) {
                return $this->registry->validateValue($key, $values[$candidate]);
            }
        }

        if (array_key_exists('default', $definition)) {
            return $this->registry->validateValue($key, $definition['default']);
        }

        return null;
    }

    /**
     * @param array<string, array{global?: mixed, organization?: mixed, unit?: mixed}> $valuesByKey
     * @return array<string, mixed>
     */
    public function resolveAll(array $valuesByKey): array
    {
        $resolved = [];

        foreach ($this->registry->all() as $key => $_definition) {
            $resolved[$key] = $this->resolve($key, $valuesByKey[$key] ?? []);
        }

        return $resolved;
    }
}
