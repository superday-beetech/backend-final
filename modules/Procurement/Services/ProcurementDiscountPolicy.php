<?php

declare(strict_types=1);

namespace Modules\Procurement\Services;

use Modules\Core\Exceptions\DomainException;

/** Pure monetary policy checks for PO item and header discounts. */
final class ProcurementDiscountPolicy
{
    public static function assertItemDiscount(
        string $gross,
        string $discount,
        float $maxPercent
    ): void {
        if (bccomp($discount, $gross, 2) > 0) {
            throw DomainException::validation('Diskon melebihi nilai item.');
        }

        $limit = bcdiv(
            bcmul($gross, number_format($maxPercent, 4, '.', ''), 8),
            '100',
            2
        );

        if (bccomp($discount, $limit, 2) > 0) {
            throw DomainException::validation(
                "Diskon item melebihi batas kebijakan Procurement ({$maxPercent}%)."
            );
        }
    }

    public static function assertHeaderDiscount(
        string $subtotal,
        string $discount,
        float $maxPercent
    ): void {
        if (bccomp($discount, $subtotal, 2) > 0) {
            throw DomainException::validation('Diskon melebihi subtotal Purchase Order.');
        }

        $limit = bcdiv(
            bcmul($subtotal, number_format($maxPercent, 4, '.', ''), 8),
            '100',
            2
        );

        if (bccomp($discount, $limit, 2) > 0) {
            throw DomainException::validation(
                "Diskon total Purchase Order melebihi batas kebijakan Procurement ({$maxPercent}%)."
            );
        }
    }
}
