<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

/**
 * Normalisasi payload untuk hashing idempotency.
 * Perilaku HARUS identik dengan normalizeHashValue()/canonicalDecimal()
 * lama — jangan diubah tanpa menambah test snapshot hash.
 */
final class SaleHashNormalizer
{
    public function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(
                    fn ($item) => $this->normalize($item),
                    $value
                );
            }

            ksort($value);

            foreach ($value as $key => $item) {
                $value[$key] = $this->normalize($item);
            }

            return $value;
        }

        // 10000, 10000.0, "10000", "10000.00" menghasilkan representasi sama.
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return $this->canonicalDecimal(sprintf('%.6F', $value));
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return preg_match('/^-?\d+\.\d+$/', $trimmed) === 1
                ? $this->canonicalDecimal($trimmed)
                : $trimmed;
        }

        return $value;
    }

    private function canonicalDecimal(string $value): string
    {
        $value = rtrim(rtrim($value, '0'), '.');

        return ($value === '' || $value === '-') ? '0' : $value;
    }
}
