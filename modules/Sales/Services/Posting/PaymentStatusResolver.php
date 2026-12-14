<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Posting;

/**
 * Penentuan status pembayaran transaksi.
 *
 * Body identik dengan SalesService::resolvePaymentStatus().
 * Murni, tanpa dependency.
 */
final class PaymentStatusResolver
{
    public function resolve(
        float $totalAmount,
        float $paidAmount
    ): string {
        $remaining = round($totalAmount - $paidAmount, 2);

        if ($remaining <= 0) {
            return 'paid';
        }

        return $paidAmount > 0 ? 'partial' : 'unpaid';
    }
}
