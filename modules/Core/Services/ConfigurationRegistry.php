<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use InvalidArgumentException;

/**
 * Runtime-independent registry for configuration definitions.
 *
 * Definitions describe policy; persisted values remain in the existing
 * settings / tbl_settings stores. Never put tenant values in this registry.
 */
final class ConfigurationRegistry
{
    private const TYPES = ['string', 'integer', 'float', 'boolean', 'json'];
    private const SCOPES = ['global', 'organization', 'unit'];
    private const INPUT_TYPES = ['input', 'textarea', 'radio', 'checkbox', 'dropdown', 'timezones', 'file'];
    private const FIELD_INPUT_TYPES = [
        'text', 'textarea', 'select', 'color', 'number', 'switch',
        'checkbox', 'checkbox-group', 'radio', 'file', 'json',
    ];

    /** @return list<string> */
    public static function supportedTypes(): array
    {
        return self::TYPES;
    }

    /** @return list<string> */
    public static function supportedScopes(): array
    {
        return self::SCOPES;
    }

    /** @return list<string> */
    public static function supportedInputTypes(): array
    {
        return self::INPUT_TYPES;
    }

    /** @return list<string> */
    public static function supportedTenantScopes(): array
    {
        return ['organization', 'unit'];
    }

    /** @return list<string> */
    public static function supportedFieldInputTypes(): array
    {
        return self::FIELD_INPUT_TYPES;
    }

    public static function normalizeType(?string $type): string
    {
        return match (strtolower((string) $type)) {
            'bool', 'boolean' => 'boolean',
            'int', 'integer' => 'integer',
            'float', 'double' => 'float',
            'array', 'json', 'object' => 'json',
            default => 'string',
        };
    }

    /** @var array<string, array<string, mixed>> */
    private array $definitions = [];

    /**
     * @param array<string, array<string, mixed>> $definitions
     */
    public function __construct(array $definitions)
    {
        foreach ($definitions as $key => $definition) {
            if (!is_string($key) || !$this->validKey($key)) {
                throw new InvalidArgumentException('Configuration key tidak valid.');
            }

            if (!is_array($definition)) {
                throw new InvalidArgumentException("Definisi {$key} harus berupa array.");
            }

            $this->definitions[$key] = $this->normalizeDefinition($key, $definition);
        }
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->definitions);
    }

    /** @return array<string, mixed> */
    public function get(string $key): array
    {
        if (!$this->has($key)) {
            throw new InvalidArgumentException("Configuration {$key} belum terdaftar.");
        }

        return $this->definitions[$key];
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->definitions;
    }


    /**
     * Parse API input into the canonical PHP type used by configuration.
     *
     * @throws InvalidArgumentException
     * @throws \JsonException
     */
    public static function parseValue(mixed $value, string $type): mixed
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Tipe data tidak didukung.');
        }

        return match ($type) {
            'string' => is_scalar($value) || $value === null
                ? (string) ($value ?? '')
                : throw new InvalidArgumentException('Nilai string tidak valid.'),
            'integer' => filter_var(
                is_scalar($value) ? (string) $value : '',
                FILTER_VALIDATE_INT
            ) !== false
                ? (int) $value
                : throw new InvalidArgumentException('Nilai harus berupa bilangan bulat.'),
            'float' => is_numeric($value) && is_finite((float) $value)
                ? (float) $value
                : throw new InvalidArgumentException('Nilai harus berupa angka yang valid.'),
            'boolean' => is_bool($value)
                ? $value
                : (!is_scalar($value)
                    ? throw new InvalidArgumentException('Nilai boolean tidak valid.')
                    : match (strtolower(trim((string) $value))) {
                        'true', '1', 'yes', 'on' => true,
                        'false', '0', 'no', 'off' => false,
                        default => throw new InvalidArgumentException('Nilai boolean tidak valid.'),
                    }),
            'json' => self::parseJsonValue($value),
        };
    }

    /**
     * @throws \JsonException
     */
    private static function parseJsonValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        }

        json_encode($value, JSON_THROW_ON_ERROR);

        return $value;
    }

    public function validateValue(string $key, mixed $value): mixed
    {
        $definition = $this->get($key);

        if ($value === null) {
            if (($definition['nullable'] ?? false) === true) {
                return null;
            }

            throw new InvalidArgumentException("Configuration {$key} tidak boleh null.");
        }

        $type = $definition['type'];

        $valid = match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'float' => (is_float($value) || is_int($value)) && is_finite((float) $value),
            'boolean' => is_bool($value),
            'json' => is_array($value) || is_object($value)
                || is_string($value) || is_int($value) || is_float($value) || is_bool($value),
            default => false,
        };

        if (!$valid) {
            throw new InvalidArgumentException("Tipe nilai configuration {$key} harus {$type}.");
        }

        if (isset($definition['options']) && !in_array($value, $definition['options'], true)) {
            throw new InvalidArgumentException("Nilai configuration {$key} tidak termasuk pilihan yang diizinkan.");
        }

        if (isset($definition['min']) && is_numeric($value) && $value < $definition['min']) {
            throw new InvalidArgumentException("Nilai configuration {$key} di bawah batas minimum.");
        }

        if (isset($definition['max']) && is_numeric($value) && $value > $definition['max']) {
            throw new InvalidArgumentException("Nilai configuration {$key} melebihi batas maksimum.");
        }

        return $value;
    }

    private function normalizeDefinition(string $key, array $definition): array
    {
        $allowed = ['type', 'scope', 'store', 'default', 'nullable', 'options', 'min', 'max', 'description'];
        $unknown = array_diff(array_keys($definition), $allowed);

        if ($unknown !== []) {
            throw new InvalidArgumentException(
                "Definisi {$key} memiliki properti tidak dikenal: " . implode(', ', $unknown)
            );
        }

        $type = $definition['type'] ?? null;
        $scope = $definition['scope'] ?? null;
        $store = $definition['store'] ?? null;

        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Tipe configuration {$key} tidak didukung.");
        }

        if (!in_array($scope, self::SCOPES, true)) {
            throw new InvalidArgumentException("Scope configuration {$key} tidak didukung.");
        }

        $expectedStore = $scope === 'global' ? 'settings' : 'tbl_settings';
        if ($store !== null && $store !== $expectedStore) {
            throw new InvalidArgumentException("Storage configuration {$key} tidak sesuai dengan scope {$scope}.");
        }

        $definition['store'] = $expectedStore;
        $definition['nullable'] = $definition['nullable'] ?? false;

        if (!is_bool($definition['nullable'])) {
            throw new InvalidArgumentException("Nullable configuration {$key} harus boolean.");
        }

        if (isset($definition['options'])) {
            if (!is_array($definition['options']) || $definition['options'] === []) {
                throw new InvalidArgumentException("Options configuration {$key} harus berupa array tidak kosong.");
            }
        }

        foreach (['min', 'max'] as $bound) {
            if (isset($definition[$bound]) && (!is_numeric($definition[$bound]) || !in_array($type, ['integer', 'float'], true))) {
                throw new InvalidArgumentException("Batas {$bound} configuration {$key} hanya berlaku untuk tipe numerik.");
            }
        }

        if (isset($definition['min'], $definition['max']) && $definition['min'] > $definition['max']) {
            throw new InvalidArgumentException("Rentang configuration {$key} tidak valid.");
        }

        if (array_key_exists('default', $definition)) {
            $this->assertDefinitionDefault($key, $definition);
        }

        if (isset($definition['description']) && !is_string($definition['description'])) {
            throw new InvalidArgumentException("Deskripsi configuration {$key} harus berupa string.");
        }

        return $definition;
    }

    private function assertDefinitionDefault(string $key, array $definition): void
    {
        $default = $definition['default'];

        if ($default === null && ($definition['nullable'] ?? false)) {
            return;
        }

        $valid = match ($definition['type']) {
            'string' => is_string($default),
            'integer' => is_int($default),
            'float' => (is_float($default) || is_int($default)) && is_finite((float) $default),
            'boolean' => is_bool($default),
            'json' => is_array($default) || is_object($default) || is_scalar($default),
            default => false,
        };

        if (!$valid) {
            throw new InvalidArgumentException("Default configuration {$key} tidak sesuai tipe.");
        }

        if (isset($definition['options']) && !in_array($default, $definition['options'], true)) {
            throw new InvalidArgumentException("Default configuration {$key} tidak termasuk pilihan.");
        }

        if (isset($definition['min']) && is_numeric($default) && $default < $definition['min']) {
            throw new InvalidArgumentException("Default configuration {$key} di bawah batas minimum.");
        }

        if (isset($definition['max']) && is_numeric($default) && $default > $definition['max']) {
            throw new InvalidArgumentException("Default configuration {$key} melebihi batas maksimum.");
        }
    }

    private function validKey(string $key): bool
    {
        return strlen($key) <= 160
            && preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/', $key) === 1;
    }
}
