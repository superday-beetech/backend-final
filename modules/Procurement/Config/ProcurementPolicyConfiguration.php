<?php

declare(strict_types=1);

namespace Modules\Procurement\Config;

use Modules\Core\Services\ConfigurationRegistry;

/**
 * Editable purchasing business rules.
 * Numeric precision, tenant isolation, locking, and transaction safety stay code-owned.
 */
final class ProcurementPolicyConfiguration
{
    public static function registry(): ConfigurationRegistry
    {
        return new ConfigurationRegistry([
            'procurement.max_item_discount_percent' => [
                'type' => 'float',
                'scope' => 'unit',
                'default' => 100.0,
                'min' => 0,
                'max' => 100,
                'description' => 'Batas diskon maksimum per item Purchase Order dalam persen.',
            ],
            'procurement.max_header_discount_percent' => [
                'type' => 'float',
                'scope' => 'unit',
                'default' => 100.0,
                'min' => 0,
                'max' => 100,
                'description' => 'Batas diskon maksimum total Purchase Order dalam persen setelah diskon item.',
            ],
        ]);
    }
}
