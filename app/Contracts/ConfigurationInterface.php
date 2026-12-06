<?php

namespace App\Contracts;

interface ConfigurationInterface
{
    public function get(string $name, mixed $default = null): mixed;
    public function set(string $name, mixed $value, ?int $organizationId = null, ?int $unitId = null): bool;
    public function getAll(?string $type = null): array;
    public function clearCache(): void;
}
