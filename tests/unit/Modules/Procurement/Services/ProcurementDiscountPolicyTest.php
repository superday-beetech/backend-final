<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Procurement\Services;

use Modules\Core\Exceptions\DomainException;
use Modules\Procurement\Services\ProcurementDiscountPolicy;
use PHPUnit\Framework\TestCase;

final class ProcurementDiscountPolicyTest extends TestCase
{
    public function testItemDiscountAtTheRoundedDownLimitIsAccepted(): void
    {
        ProcurementDiscountPolicy::assertItemDiscount('1.01', '0.50', 50.0);
        self::assertTrue(true);
    }

    public function testItemDiscountCannotExceedTheConfiguredLimitByOneCent(): void
    {
        $this->expectException(DomainException::class);
        ProcurementDiscountPolicy::assertItemDiscount('1.01', '0.51', 50.0);
    }

    public function testHeaderDiscountUsesSubtotalAfterItemDiscounts(): void
    {
        ProcurementDiscountPolicy::assertHeaderDiscount('80.00', '20.00', 25.0);
        self::assertTrue(true);
    }

    public function testHeaderDiscountCannotExceedConfiguredLimit(): void
    {
        $this->expectException(DomainException::class);
        ProcurementDiscountPolicy::assertHeaderDiscount('80.00', '20.01', 25.0);
    }
}
