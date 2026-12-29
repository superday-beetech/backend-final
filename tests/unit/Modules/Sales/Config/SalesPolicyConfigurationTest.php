<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Sales\Config;

use InvalidArgumentException;
use Modules\Sales\Config\SalesPolicyConfiguration;
use PHPUnit\Framework\TestCase;

final class SalesPolicyConfigurationTest extends TestCase
{
    public function testBusinessPolicyDefinitionsHaveSafeDefaultsAndBounds(): void
    {
        $registry = SalesPolicyConfiguration::registry();

        self::assertSame('enforce', $registry->get('sales.price_mode')['default']);
        self::assertSame(['off', 'warn', 'enforce'], $registry->get('sales.price_mode')['options']);
        self::assertSame(100.0, $registry->get('sales.max_item_discount_percent')['default']);
        self::assertSame(100.0, $registry->get('sales.max_header_discount_percent')['default']);
        self::assertSame('client', $registry->get('sales.tax_mode')['default']);
        self::assertSame(0.0, $registry->get('sales.tax_rate_percent')['default']);
        self::assertSame(24, $registry->get('sales.sale_date_max_age_hours')['default']);
        self::assertSame(['client', 'server'], $registry->get('sales.tax_mode')['options']);
    }

    public function testDiscountAndTaxRatesCannotExceedOneHundredPercent(): void
    {
        $registry = SalesPolicyConfiguration::registry();

        $this->expectException(InvalidArgumentException::class);
        $registry->validateValue('sales.tax_rate_percent', 100.01);
    }

    public function testSaleDateWindowCannotExceedSevenDays(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SalesPolicyConfiguration::registry()->validateValue(
            'sales.sale_date_max_age_hours',
            169
        );
    }
}
