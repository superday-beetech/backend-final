<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Sales\Config\SalesPolicy;

/**
 * Normalisasi tanggal penjualan & jatuh tempo.
 * Body identik dengan normalizeDate()/normalizeDueDate() lama.
 */
final class DateNormalizer
{
    private const MAX_DUE_DATE_HORIZON_DAYS = 365;

    private SaleClock $clock;
    private SalesPolicy $policy;

    public function __construct(SaleClock $clock, SalesPolicy $policy)
    {
        $this->clock = $clock;
        $this->policy = $policy;
    }

    public function saleDate(mixed $value): string
    {
        $now = $this->clock->now();

        if ($value === null || trim((string) $value) === '') {
            return $now->format('Y-m-d H:i:s');
        }

        $text = trim((string) $value);
        $tz = $now->getTimezone();
        $date = null;

        $formats = [
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d\TH:i:s',
            'Y-m-d\TH:i:s.v',
            'Y-m-d\TH:i:sp',
            'Y-m-d\TH:i:s.vp',
        ];

        foreach ($formats as $format) {
            $candidate = DateTimeImmutable::createFromFormat(
                '!' . $format,
                $text,
                $tz
            );
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $candidate !== false
                && (
                    $errors === false
                    || ($errors['warning_count'] === 0
                        && $errors['error_count'] === 0)
                )
            ) {
                $date = $candidate;
                break;
            }
        }

        if ($date === null) {
            throw new InvalidArgumentException(
                'Format tanggal penjualan tidak valid.'
            );
        }

        // Bandingkan dalam zona waktu aplikasi.
        $date = $date->setTimezone($tz);

        $maxAge = max(0, $this->policy->saleDateMaxAgeHours);

        $tooOld = $maxAge > 0
            ? $date < $now->modify("-{$maxAge} hours")
            : $date->format('Y-m-d') !== $now->format('Y-m-d');

        if ($tooOld || $date > $now->modify('+5 minutes')) {
            throw new InvalidArgumentException(
                $maxAge > 0
                    ? "Tanggal penjualan POS tidak boleh lebih dari {$maxAge} jam yang lalu."
                    : 'Tanggal penjualan POS harus hari ini.'
            );
        }

        return $date->format('Y-m-d H:i:s');
    }

    public function dueDate(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            throw new InvalidArgumentException(
                'Tanggal jatuh tempo wajib diisi.'
            );
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || (
                $errors !== false
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            )
            || $date->format('Y-m-d') !== $text
        ) {
            throw new InvalidArgumentException(
                'Format tanggal jatuh tempo tidak valid.'
            );
        }

        $today = $this->clock->now()->setTime(0, 0, 0);

        if ($date < $today) {
            throw new InvalidArgumentException(
                'Tanggal jatuh tempo tidak boleh sebelum hari ini.'
            );
        }

        $maxDate = $today->modify(
            '+' . self::MAX_DUE_DATE_HORIZON_DAYS . ' days'
        );

        if ($date > $maxDate) {
            throw new InvalidArgumentException(
                'Tanggal jatuh tempo tidak boleh lebih dari '
                . self::MAX_DUE_DATE_HORIZON_DAYS
                . ' hari.'
            );
        }

        return $date->format('Y-m-d');
    }
}
