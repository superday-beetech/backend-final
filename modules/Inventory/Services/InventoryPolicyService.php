<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Models\OrganizationSettingModel;
use Modules\Core\Services\ConfigurationRegistry;
use Modules\Inventory\Config\InventoryPolicyConfiguration;

/**
 * Resolves inventory behavior from global -> organization -> unit -> product.
 * Product overrides are only read after verifying that the product is visible
 * to the active organization (organization-owned or shared).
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

    public function resolve(int $organizationId, int $unitId, int $productId): array
    {
        if ($organizationId < 1 || $unitId < 1 || $productId < 1) {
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
        $policy = [];

        foreach ($registry->all() as $settingName => $definition) {
            $policy[substr($settingName, strlen('inventory.'))] = $definition['default'];
        }

        // Platform-wide baseline comes from cakra.settings. Tenant overrides
        // remain in cakra_apps.tbl_settings and are applied afterwards.
        $globalKeys = array_map(
            static fn (string $settingName): string => substr($settingName, strlen('inventory.')),
            array_keys($registry->all())
        );
        $globalRows = $this->globalSettingsDb->table('settings')
            ->select('key, value')
            ->where('class', 'Inventory')
            ->where('context', null)
            ->whereIn('key', $globalKeys)
            ->get()
            ->getResultArray();

        foreach ($globalRows as $setting) {
            $settingName = 'inventory.' . (string) $setting['key'];
            if (!$registry->has($settingName)) {
                continue;
            }

            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue(
                $setting['value'] ?? null,
                $definition['type']
            );
            $policy[substr($settingName, strlen('inventory.'))] =
                $registry->validateValue($settingName, $parsed);
        }

        foreach ($this->settings->getResolvedSettings($organizationId, $unitId, 'inventory') as $setting) {
            $name = (string) ($setting['name'] ?? '');
            $value = (string) ($setting['value'] ?? '');

            if (!str_starts_with($name, 'inventory.') || !$registry->has($name)) {
                continue;
            }

            $key = substr($name, strlen('inventory.'));
            $settingName = $name;
            $definition = $registry->get($settingName);
            $parsed = ConfigurationRegistry::parseValue($value, $definition['type']);
            $policy[$key] = $registry->validateValue($settingName, $parsed);
        }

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
}
