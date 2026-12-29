<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Procurement\Config;

use InvalidArgumentException;
use Modules\Procurement\Config\ProcurementPolicyConfiguration;
use PHPUnit\Framework\TestCase;

final class ProcurementPolicyConfigurationTest extends TestCase
{
    public function testDiscountPoliciesPreserveLegacyDefaultsAndUseUnitScope(): void
    {
        $registry = ProcurementPolicyConfiguration::registry();

        self::assertSame(100.0, $registry->get('procurement.max_item_discount_percent')['default']);
        self::assertSame(100.0, $registry->get('procurement.max_header_discount_percent')['default']);
        self::assertSame('unit', $registry->get('procurement.max_item_discount_percent')['scope']);
        self::assertSame('unit', $registry->get('procurement.max_header_discount_percent')['scope']);
    }

    public function testDiscountPolicyCannotExceedOneHundredPercent(): void
    {
        $registry = ProcurementPolicyConfiguration::registry();

        $this->expectException(InvalidArgumentException::class);
        $registry->validateValue('procurement.max_item_discount_percent', 100.01);
    }

    public function testDiscountPolicyCannotBeNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProcurementPolicyConfiguration::registry()->validateValue(
            'procurement.max_header_discount_percent',
            -0.01
        );
    }
}
