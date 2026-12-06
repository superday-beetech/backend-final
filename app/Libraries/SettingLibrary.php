<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Contracts\ConfigurationInterface;
use App\Models\SettingModel;
use CodeIgniter\Cache\CacheInterface;
use Config\Services;
use Modules\Core\Contracts\OrganizationContextInterface;

class SettingLibrary implements ConfigurationInterface
{
    private const CACHE_TTL    = 600;
    private const CACHE_PREFIX = 'business_settings_';

    private CacheInterface $cache;

    public function __construct(
        private readonly SettingModel $model,
        private readonly OrganizationContextInterface $orgContext,
        ?CacheInterface $cache = null
    ) {
        $this->cache = $cache ?? Services::cache();
    }

    public function get(string $name, mixed $default = null, ?int $userId = null): mixed
    {
        $resolvedUserId = $userId ?? $this->resolveCurrentUserId();
        $ctx            = $resolvedUserId > 0
            ? $this->orgContext->getCurrentContext($resolvedUserId)
            : null;

        $orgId  = isset($ctx['organization']['id']) ? (int) $ctx['organization']['id'] : null;
        $unitId = isset($ctx['unit']['id']) ? (int) $ctx['unit']['id'] : null;

        $settings = $this->getAllScoped(null, $orgId, $unitId);

        return $settings[$name] ?? $default;
    }

    public function getAll(?string $type = null): array
    {
        $userId = $this->resolveCurrentUserId();
        $ctx    = $userId > 0 ? $this->orgContext->getCurrentContext($userId) : null;

        $orgId  = isset($ctx['organization']['id']) ? (int) $ctx['organization']['id'] : null;
        $unitId = isset($ctx['unit']['id']) ? (int) $ctx['unit']['id'] : null;

        return $this->getAllScoped($type, $orgId, $unitId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAllScoped(
        ?string $type = null,
        ?int $organizationId = null,
        ?int $unitId = null
    ): array {
        $cacheKey = self::CACHE_PREFIX . md5((string) json_encode([
            $type,
            $organizationId,
            $unitId,
        ]));

        $cached = $this->cache->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $rows     = $this->model->getActiveSettings($type, $organizationId, $unitId);
        $settings = [];

        foreach ($rows as $row) {
            $settings[(string) $row['name']] = $this->castValue(
                (string) ($row['value'] ?? ''),
                (string) ($row['input_type'] ?? 'input')
            );
        }

        $this->cache->save($cacheKey, $settings, self::CACHE_TTL);

        return $settings;
    }

    public function set(
        string $name,
        mixed $value,
        ?int $organizationId = null,
        ?int $unitId = null
    ): bool {
        $userId    = $this->resolveCurrentUserId();
        $updatedBy = $userId > 0 ? $userId : null;

        $saved = $this->model->setValue($name, $value, $organizationId, $unitId, $updatedBy);
        if ($saved) {
            $this->clearCache();
        }

        return $saved;
    }

    public function clearCache(): void
    {
        if (method_exists($this->cache, 'deleteMatching')) {
            $this->cache->deleteMatching(self::CACHE_PREFIX . '*');
        }
    }

    private function castValue(string $value, string $inputType): mixed
    {
        return match ($inputType) {
            'checkbox' => in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true),
            default    => $value,
        };
    }

    private function resolveCurrentUserId(): int
    {
        if (function_exists('auth')) {
            foreach (['tokens', 'session'] as $driver) {
                try {
                    $id = auth($driver)->id();
                    if ($id !== null) {
                        return (int) $id;
                    }
                } catch (\Throwable) {
                    // Lanjut ke driver autentikasi berikutnya.
                }
            }
        }

        return 0;
    }
}
