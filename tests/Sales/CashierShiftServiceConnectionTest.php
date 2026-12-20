<?php

declare(strict_types=1);

namespace Tests\Sales;

use CodeIgniter\Database\BaseConnection;
use Modules\Sales\Services\CashierShiftService;
use PHPUnit\Framework\TestCase;

final class CashierShiftServiceConnectionTest extends TestCase
{
    public function testInjectedConnectionIsReusedForTransactionalShiftLocking(): void
    {
        $connection = $this->createMock(BaseConnection::class);

        $service = new CashierShiftService($connection);

        $property = new \ReflectionProperty(CashierShiftService::class, 'db');

        self::assertSame(
            $connection,
            $property->getValue($service),
            'CashierShiftService must use the caller connection so FOR UPDATE participates in the sale transaction.'
        );
    }
}
