<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Posting;

use InvalidArgumentException;
use Modules\Core\Exceptions\BusinessRuleException;
use Modules\Sales\Services\Support\DateNormalizer;
use Modules\Sales\Services\Support\SaleValidator;

/**
 * Resolusi settlement pembayaran: paid / partial / receivable.
 *
 * Body identik dengan:
 * - SalesService::applyPaidRounding()
 * - SalesService::resolvePaidAmount()
 * - SalesService::resolvePaymentMethod()
 * - SalesService::resolveRequestedSettlementMode()
 * - SalesService::resolveSettlement()
 *
 * Tidak membuka transaksi.
 */
final class SettlementResolver
{
    private const PAYMENT_METHODS = [
        'cash',
        'transfer',
        'qris',
        'debit',
        'credit',
        'other',
    ];

    private const SETTLEMENT_MODES = [
        'paid',
        'partial',
        'receivable',
    ];

    private const MAX_PAYMENT_ROUNDING_TOLERANCE = 0.05;
    private const EPSILON = 0.000001;

    private SaleValidator $validator;
    private DateNormalizer $dateNormalizer;

    public function __construct(
        SaleValidator $validator,
        DateNormalizer $dateNormalizer
    ) {
        $this->validator = $validator;
        $this->dateNormalizer = $dateNormalizer;
    }

    /**
     * Pembulatan pembayaran lunas terhadap total server (toleransi kecil).
     * Body identik dengan applyPaidRounding().
     */
    public function applyPaidRounding(array $payment, float $total): array
    {
        if (($payment['settlement_mode'] ?? '') !== 'paid') {
            return $payment;
        }

        $paid = round(
            $this->validator->numericValue(
                $payment['amount'] ?? 0,
                'Jumlah pembayaran'
            ),
            2
        );

        $delta = abs($paid - $total);

        if (
            $delta > self::EPSILON
            && $delta <= self::MAX_PAYMENT_ROUNDING_TOLERANCE
        ) {
            $payment['amount'] = $total;
            $payment['applied_amount'] = $total;
        }

        return $payment;
    }

    /**
     * Body identik dengan resolvePaidAmount().
     */
    public function resolvePaidAmount(
        array $payment,
        float $totalAmount
    ): float {
        $paidAmount = round(
            $this->validator->numericValue(
                $payment['amount'] ?? null,
                'Jumlah pembayaran'
            ),
            2
        );

        $appliedRaw = $payment['applied_amount']
            ?? $payment['amount']
            ?? 0;

        $appliedAmount = round(
            $this->validator->numericValue(
                $appliedRaw,
                'Nominal pembayaran diterapkan'
            ),
            2
        );

        if (
            $paidAmount < 0
            || $paidAmount > $totalAmount
            || abs($paidAmount - $appliedAmount) > 0.001
        ) {
            throw new InvalidArgumentException(
                'Nominal pembayaran tidak valid atau tidak konsisten.'
            );
        }

        return $paidAmount;
    }

    /**
     * Body identik dengan resolvePaymentMethod().
     */
    public function resolvePaymentMethod(
        array $payment,
        float $paidAmount
    ): ?string {
        if ($paidAmount <= 0) {
            return null;
        }

        $method = trim(
            (string) ($payment['payment_method'] ?? '')
        );

        if (!in_array($method, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException(
                'Metode pembayaran tidak valid.'
            );
        }

        return $method;
    }

    /**
     * Body identik dengan resolveRequestedSettlementMode().
     */
    public function resolveRequestedMode(array $payment): string
    {
        $mode = trim(
            (string) ($payment['settlement_mode'] ?? '')
        );

        if (!in_array($mode, self::SETTLEMENT_MODES, true)) {
            throw new InvalidArgumentException(
                'Mode pembayaran tidak valid.'
            );
        }

        return $mode;
    }

    /**
     * Body identik dengan resolveSettlement().
     *
     * @return array{
     *     settlement_mode:string,
     *     due_date:?string,
     *     amount_received:float,
     *     change_amount:float
     * }
     */
    public function resolve(
        array $sale,
        float $totalAmount,
        float $paidAmount,
        ?string $paymentMethod,
        array $payment,
        string $requestedSettlementMode
    ): array {
        $totalAmount = round($totalAmount, 2);
        $paidAmount = round($paidAmount, 2);

        if (
            !is_finite($totalAmount)
            || !is_finite($paidAmount)
            || $totalAmount <= 0
            || $paidAmount < 0
            || $paidAmount > $totalAmount
        ) {
            throw new InvalidArgumentException(
                'Nominal transaksi atau pembayaran tidak valid.'
            );
        }

        if ($paidAmount > 0) {
            if (
                $paymentMethod === null
                || !in_array($paymentMethod, self::PAYMENT_METHODS, true)
            ) {
                throw new InvalidArgumentException(
                    'Metode pembayaran wajib dipilih.'
                );
            }
        } else {
            $paymentMethod = null;
        }

        $remaining = round($totalAmount - $paidAmount, 2);

        if ($remaining <= 0) {
            $settlementMode = 'paid';
        } elseif ($paidAmount > 0) {
            $settlementMode = 'partial';
        } else {
            $settlementMode = 'receivable';
        }

        if ($settlementMode !== $requestedSettlementMode) {
            throw new InvalidArgumentException(
                'Mode pembayaran tidak sesuai dengan nominal pembayaran.'
            );
        }

        $dueDate = null;

        if ($remaining > 0) {
            if (empty($sale['customer_id'])) {
                throw new BusinessRuleException(
                    'Pelanggan wajib dipilih untuk transaksi tempo atau piutang.'
                );
            }

            $dueDate = $this->dateNormalizer->dueDate(
                $payment['due_date'] ?? null
            );
        }

        if (
            in_array($paymentMethod, ['transfer', 'qris'], true)
            && !filter_var(
                $payment['payment_confirmed'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            throw new BusinessRuleException(
                'Pembayaran transfer atau QRIS harus dikonfirmasi kasir.'
            );
        }

        $amountReceived = $paidAmount;
        $changeAmount = 0.00;

        if ($paymentMethod === 'cash') {
            $received = round(
                $this->validator->numericValue(
                    $payment['amount_received'] ?? 0,
                    'Uang diterima'
                ),
                2
            );

            if ($received < 0) {
                throw new InvalidArgumentException(
                    'Uang diterima tidak boleh negatif.'
                );
            }

            if ($received == 0.0) {
                $received = $paidAmount;
            }

            if ($received < $paidAmount) {
                throw new InvalidArgumentException(
                    'Uang diterima kurang dari jumlah pembayaran.'
                );
            }

            $amountReceived = $received;

            $changeAmount = round(
                $amountReceived - $paidAmount,
                2
            );

            if (
                $settlementMode === 'partial'
                && $changeAmount > 0
            ) {
                throw new InvalidArgumentException(
                    'Pembayaran tunai sebagian harus sesuai dengan uang yang diterima.'
                );
            }
        }

        return [
            'settlement_mode' => $settlementMode,
            'due_date'        => $dueDate,
            'amount_received' => $amountReceived,
            'change_amount'   => $changeAmount,
        ];
    }
}
