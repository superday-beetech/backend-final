<?php

declare(strict_types=1);

namespace Modules\Sales\Config;

use Modules\Core\Services\ConfigurationRegistry;

/**
 * Business-editable Sales policy definitions.
 * Technical concurrency, authorization, and idempotency controls stay in code.
 */
final class SalesPolicyConfiguration
{
    public static function registry(): ConfigurationRegistry
    {
        return new ConfigurationRegistry([
            'sales.price_mode' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'enforce',
                'options' => ['off', 'warn', 'enforce'],
                'description' => 'Kebijakan validasi harga jual terhadap harga referensi.',
            ],
            'sales.max_item_discount_percent' => [
                'type' => 'float',
                'scope' => 'unit',
                'default' => 100.0,
                'min' => 0,
                'max' => 100,
                'description' => 'Batas diskon maksimum per item dalam persen.',
            ],
            'sales.max_header_discount_percent' => [
                'type' => 'float',
                'scope' => 'unit',
                'default' => 100.0,
                'min' => 0,
                'max' => 100,
                'description' => 'Batas diskon maksimum per transaksi dalam persen.',
            ],
            'sales.tax_mode' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'client',
                'options' => ['client', 'server'],
                'description' => 'Sumber perhitungan pajak transaksi.',
            ],
            'sales.tax_rate_percent' => [
                'type' => 'float',
                'scope' => 'unit',
                'default' => 0.0,
                'min' => 0,
                'max' => 100,
                'description' => 'Tarif pajak default dalam persen ketika perhitungan dilakukan server.',
            ],
            'sales.sale_date_max_age_hours' => [
                'type' => 'integer',
                'scope' => 'unit',
                'default' => 24,
                'min' => 0,
                'max' => 168,
                'description' => 'Batas umur tanggal penjualan untuk sinkronisasi transaksi offline dalam jam.',
            ],
        ]);
    }
}
