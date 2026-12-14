<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Support;

use InvalidArgumentException;
use DateTimeImmutable;

trait InventoryValidationHelpers
{
    /**
     * Validate YYYY-MM-DD date.
     */
    private function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false
            && $parsed->format('Y-m-d') === $date;
    }

    private function nonNegativeInteger(mixed $value, string $label): int
    {
        if (
            is_bool($value)
            || (!is_int($value) && !is_string($value))
            || !preg_match('/^(0|[1-9][0-9]*)$/', (string) $value)
        ) {
            throw new InvalidArgumentException($label . ' harus berupa bilangan bulat nol atau positif.');
        }

        return (int) $value;
    }

    private function nullablePositiveInteger(mixed $value, string $label): ?int
    {
        return $value === null ? null : $this->positiveInteger($value, $label);
    }

    private function positiveInteger(mixed $value, string $label): int
    {
        if (
            is_bool($value)
            || (!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9][0-9]*$/', (string) $value)
        ) {
            throw new InvalidArgumentException($label . ' harus berupa bilangan bulat positif.');
        }

        $number = (int) $value;
        if ($number < 1) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }

        return $number;
    }

    private function paginationData(
        int $page,
        int $perPage,
        int $total
    ): array {
        $totalPages = (int) ceil($total / $perPage);

        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_next' => $page < $totalPages,
            'has_prev' => $page > 1,
        ];
    }

    /**
     * Generate an immutable internal identity for one inventory lot.
     * Supplier/manufacturer lot numbers remain optional descriptive data.
     */
    private function generateLotCode(): string
    {
        return 'LOT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
    }
}
