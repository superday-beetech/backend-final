<?php

declare(strict_types=1);

namespace Modules\\Return\\Support;

use RuntimeException;

/**
 * Decimal-safe helpers for purchase-return credits.
 * All money rounding is half-up and uses BCMath, never binary floats.
 */
final class ReturnCreditMath
{
    public static function min(string $a, string $b, int $scale = 3): string
    {
        return bccomp($a, $b, $scale) <= 0
            ? bcadd($a, '0', $scale)
            : bcadd($b, '0', $scale);
    }

    public static function roundMoney(string $value): string
    {
        if (bccomp($value, '0', 12) < 0) {
            $absolute = bcmul($value, '-1', 12);
            return bcmul(self::roundMoney($absolute), '-1', 2);
        }

        $minorUnits = bcadd(bcmul($value, '100', 12), '0.5', 0);
        return bcdiv($minorUnits, '100', 2);
    }

    public static function prorate(string $amount, string $part, string $whole): string
    {
        if (bccomp($whole, '0', 8) <= 0 || bccomp($part, '0', 8) <= 0) {
            return '0.00';
        }

        $ratio = bcdiv($part, $whole, 12);
        return self::roundMoney(bcmul($amount, $ratio, 12));
    }

    /**
     * Gross supplier credit and its input-tax component for a returned quantity.
     * Header discount/tax are allocated proportionally across invoice lines.
     *
     * @return array{credit:string,tax:string}
     */
    public static function credit(array $line, array $invoice, string $lineTotals, string $quantity): array
    {
        $lineQuantity = (string) ($line['quantity_base'] ?? '0');
        if (
            bccomp($lineTotals, '0', 2) <= 0
            || bccomp($lineQuantity, '0', 3) <= 0
            || bccomp($quantity, '0', 3) <= 0
        ) {
            return ['credit' => '0.00', 'tax' => '0.00'];
        }

        $share = bcdiv((string) $line['total_amount'], $lineTotals, 12);
        $quantityRatio = bcdiv($quantity, $lineQuantity, 12);
        $creditableInvoiceTotal = bcsub(
            (string) $invoice['total_amount'],
            (string) ($invoice['other_charges'] ?? '0'),
            2
        );
        if (bccomp($creditableInvoiceTotal, '0', 2) < 0) {
            throw new RuntimeException('Nilai invoice setelah biaya tambahan tidak valid untuk kredit retur.');
        }

        $lineCredit = bcmul(
            bcmul($creditableInvoiceTotal, $share, 12),
            $quantityRatio,
            12
        );
        $allocatedHeaderTax = bcmul((string) ($invoice['tax_amount'] ?? '0'), $share, 12);
        $lineTax = bcadd((string) ($line['tax_amount'] ?? '0'), $allocatedHeaderTax, 12);
        $taxCredit = bcmul($lineTax, $quantityRatio, 12);

        return [
            'credit' => self::roundMoney($lineCredit),
            'tax' => self::roundMoney($taxCredit),
        ];
    }
}
