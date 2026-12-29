<?php

declare(strict_types=1);

namespace Modules\Inventory\Config;

use Modules\Core\Services\ConfigurationRegistry;

/**
 * Canonical configurable inventory policy definitions.
 *
 * Operational invariants remain enforced by InventoryPolicyService and the
 * inventory transaction services; this registry only defines values/options.
 */
final class InventoryPolicyConfiguration
{
    public static function registry(): ConfigurationRegistry
    {
        return new ConfigurationRegistry([
            'inventory.tracking_method' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'lot',
                'options' => ['none', 'lot', 'serial'],
                'description' => 'Metode pelacakan persediaan.',
            ],
            'inventory.issue_strategy' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'fifo',
                'options' => ['fifo', 'fefo', 'manual'],
                'description' => 'Urutan pemilihan batch saat persediaan dikeluarkan.',
            ],
            'inventory.costing_method' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'fifo',
                'options' => ['fifo', 'weighted_average'],
                'description' => 'Metode penilaian biaya persediaan.',
            ],
            'inventory.requires_expiry' => [
                'type' => 'boolean',
                'scope' => 'unit',
                'default' => false,
                'description' => 'Wajib mencatat tanggal kedaluwarsa.',
            ],
            'inventory.allow_negative_stock' => [
                'type' => 'boolean',
                'scope' => 'unit',
                'default' => false,
                'description' => 'Izinkan saldo persediaan negatif.',
            ],
            'inventory.stock_managed' => [
                'type' => 'boolean',
                'scope' => 'unit',
                'default' => true,
                'description' => 'Kelola saldo persediaan untuk produk.',
            ],
        ]);
    }
}
