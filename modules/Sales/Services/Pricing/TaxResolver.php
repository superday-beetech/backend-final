<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Pricing;

use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Support\SaleValidator;

/**
 * Resolusi nilai pajak transaksi.
 *
 * Body identik dengan SalesService::resolveTaxAmount().
 *
 * - taxMode = 'server' → server menghitung sendiri dari (subtotal - diskon).
 * - taxMode = 'client' → memakai nilai dari payload klien (divalidasi).
 */
final class TaxResolver
{
    private SalesPolicy $policy;
    private SaleValidator $validator;

    public function __construct(
        SalesPolicy $policy,
        SaleValidator $validator
    ) {
        $this->policy = $policy;
        $this->validator = $validator;
    }

    public function resolve(
        array $data,
        float $subtotal,
        float $headerDiscount
    ): float {
        if ($this->policy->taxMode === 'server') {
            $base = max(0.0, $subtotal - $headerDiscount);

            return round($base * $this->policy->taxRatePercent / 100, 2);
        }

        $tax = round(
            $this->validator->numericValue($data['tax_amount'] ?? 0, 'Pajak'),
            2
        );
        $this->validator->assertNonNegative($tax, 'Pajak');

        return $tax;
    }
}
