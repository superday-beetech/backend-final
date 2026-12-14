<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use Closure;
use DateTimeImmutable;

/**
 * Sumber waktu tunggal untuk seluruh SalesService.
 * Di-inject sebagai Closure agar mudah di-test (fixed clock).
 */
final class SaleClock
{
    /** @var Closure():DateTimeImmutable */
    private Closure $clock;

    public function __construct(?Closure $clock = null)
    {
        $this->clock = $clock
            ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now');
    }

    public function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    public function nowString(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }

    public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }
}
