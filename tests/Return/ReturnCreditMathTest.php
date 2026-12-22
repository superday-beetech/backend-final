<?php

declare(strict_types=1);

namespace Tests\Return;

use Modules\Return\Support\ReturnCreditMath;
use PHPUnit\Framework\TestCase;

final class ReturnCreditMathTest extends TestCase
{
    public function testMoneyRoundingUsesHalfUpWithoutFloatConversion(): void
    {
        self::assertSame('1.01', ReturnCreditMath::roundMoney('1.005000000000'));
        self::assertSame('1.00', ReturnCreditMath::roundMoney('1.004999999999'));
        self::assertSame('-1.01', ReturnCreditMath::roundMoney('-1.005000000000'));
    }

    public function testProratesUninvoicedGoodsReceiptCost(): void
    {
        self::assertSame('25.00', ReturnCreditMath::prorate('100.00', '2.500', '10.000'));
        self::assertSame('0.00', ReturnCreditMath::prorate('100.00', '0.000', '10.000'));
    }

    public function testCreditIncludesProportionalLineAndHeaderTax(): void
    {
        $credit = ReturnCreditMath::credit(
            [
                'quantity_base' => '10.000',
                'total_amount' => '110.00',
                'tax_amount' => '10.00',
            ],
            [
                'total_amount' => '121.00',
                'tax_amount' => '11.00',
                'other_charges' => '0.00',
            ],
            '110.00',
            '2.000'
        );

        self::assertSame('24.20', $credit['credit']);
        self::assertSame('4.20', $credit['tax']);
    }

    public function testCreditExcludesNonRefundableOtherCharges(): void
    {
        $credit = ReturnCreditMath::credit(
            [
                'quantity_base' => '5.000',
                'total_amount' => '100.00',
                'tax_amount' => '0.00',
            ],
            [
                'total_amount' => '110.00',
                'tax_amount' => '0.00',
                'other_charges' => '10.00',
            ],
            '100.00',
            '5.000'
        );

        self::assertSame('100.00', $credit['credit']);
        self::assertSame('0.00', $credit['tax']);
    }
}
