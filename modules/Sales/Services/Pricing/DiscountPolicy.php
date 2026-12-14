<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Pricing;

use InvalidArgumentException;

/**
 * Validasi diskon terhadap batas persentase kebijakan.
 *
 * Body identik dengan SalesService::assertDiscountWithinPolicy().
 *
 * Catatan toleransi: limit + 0.005 untuk mengakomodasi pembulatan
 * 2 desimal (perilaku asli dipertahankan).
 */
final class DiscountPolicy
{
    public function assertWithin(
        float $discount,
        float $base,
        float $maxPercent,
        string $label
    ): void {
        if ($maxPercent >= 100.0 || $base <= 0) {
            return;
        }

        $limit = round($base * $maxPercent / 100, 2);

        if ($discount > $limit + 0.005) {
            throw new InvalidArgumentException(
                "{$label} melebihi batas {$maxPercent}%."
            );
        }
    }
}
