<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Core\Models\OrganizationSettingModel;

/**
 * Resolves inventory behavior from global -> organization -> unit -> product.
 * Product overrides are only read after verifying that the product is visible
 * to the active organization (organization-owned or shared).
 */
final class InventoryPolicyService
{
    private OrganizationSettingModel $settings;

    public function __construct(
        private BaseConnection $apps,
        ?OrganizationSettingModel $settings = null
    ) {
        $this->settings = $settings ?? new OrganizationSettingModel();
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

        $policy = [
            'tracking_method' => 'lot',
            'issue_strategy' => 'fifo',
            'costing_method' => 'fifo',
            'requires_expiry' => false,
            'allow_negative_stock' => false,
            'stock_managed' => true,
        ];

        foreach ($this->settings->getResolvedSettings($organizationId, $unitId, 'inventory') as $setting) {
            $name = (string) ($setting['name'] ?? '');
            $value = (string) ($setting['value'] ?? '');

            $key = match ($name) {
                'inventory.tracking_method' => 'tracking_method',
                'inventory.issue_strategy' => 'issue_strategy',
                'inventory.costing_method' => 'costing_method',
                'inventory.requires_expiry' => 'requires_expiry',
                'inventory.allow_negative_stock' => 'allow_negative_stock',
                'inventory.stock_managed' => 'stock_managed',
                default => null,
            };

            if ($key === null) {
                continue;
            }

            $policy[$key] = in_array($key, [
                'requires_expiry',
                'allow_negative_stock',
                'stock_managed',
            ], true)
                ? in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true)
                : strtolower($value);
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

                $policy[$key] = in_array($key, [
                    'requires_expiry',
                    'allow_negative_stock',
                    'stock_managed',
                ], true)
                    ? (bool) $productSettings[$key]
                    : strtolower((string) $productSettings[$key]);
            }
        }

        if (!in_array($policy['tracking_method'], ['none', 'lot', 'serial'], true)) {
            throw new InvalidArgumentException('Kebijakan tracking inventory tidak valid.');
        }
        if (!in_array($policy['issue_strategy'], ['fifo', 'fefo', 'manual'], true)) {
            throw new InvalidArgumentException('Kebijakan issue strategy inventory tidak valid.');
        }
        if (!in_array($policy['costing_method'], ['fifo', 'weighted_average'], true)) {
            throw new InvalidArgumentException('Kebijakan costing inventory tidak valid.');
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
