<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use InvalidArgumentException;

/**
 * Helper validasi murni (tanpa state, tanpa DB).
 * Body identik dengan method terkait di SalesService lama.
 */
final class SaleValidator
{
    private const MAX_ABS_VALUE = 1.0E+12;

    public function assertPositiveId(int $id, string $label): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }
    }

    public function positiveInteger(
        mixed $value,
        string $label,
        int $default = 0
    ): int {
        if ($value === null || $value === '') {
            if ($default > 0) {
                return $default;
            }

            throw new InvalidArgumentException("{$label} tidak valid.");
        }

        if (
            is_bool($value)
            || (!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9][0-9]*$/', (string) $value)
        ) {
            throw new InvalidArgumentException(
                "{$label} harus berupa bilangan bulat positif."
            );
        }

        $number = (int) $value;

        if ($number < 1) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }

        return $number;
    }

    /**
     * Angka desimal biasa saja: menolak notasi eksponen ("1e3"),
     * heksadesimal, koma, dan nilai di luar batas.
     */
    public function numericValue(mixed $value, string $label): float
    {
        if (is_string($value)) {
            $value = trim($value);

            if (preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $value) !== 1) {
                throw new InvalidArgumentException(
                    "{$label} harus berupa angka."
                );
            }
        } elseif (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(
                "{$label} harus berupa angka."
            );
        }

        $number = (float) $value;

        if (!is_finite($number) || abs($number) > self::MAX_ABS_VALUE) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }

        return $number;
    }

    public function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function assertNonNegative(float $value, string $label): void
    {
        if (!is_finite($value) || $value < 0) {
            throw new InvalidArgumentException(
                "{$label} tidak boleh negatif."
            );
        }
    }
}
