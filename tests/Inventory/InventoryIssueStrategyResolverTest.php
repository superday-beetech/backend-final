<?php

declare(strict_types=1);

namespace Tests\Inventory;

use InvalidArgumentException;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\Support\InventoryIssueStrategyResolver;
use PHPUnit\Framework\TestCase;

final class InventoryIssueStrategyResolverTest extends TestCase
{
    public function testResolvesFifoCaseInsensitively(): void
    {
        self::assertSame(
            InventoryBalanceService::METHOD_FIFO,
            InventoryIssueStrategyResolver::resolve('FIFO')
        );
        self::assertSame(
            InventoryBalanceService::METHOD_FIFO,
            InventoryIssueStrategyResolver::resolve(' fifo ')
        );
    }

    public function testResolvesFefo(): void
    {
        self::assertSame(
            InventoryBalanceService::METHOD_FEFO,
            InventoryIssueStrategyResolver::resolve('fefo')
        );
    }

    public function testResolvesManualBatchSelection(): void
    {
        self::assertSame(
            'MANUAL',
            InventoryIssueStrategyResolver::resolve('manual')
        );
    }

    public function testRejectsUnknownStrategy(): void
    {
        $this->expectException(InvalidArgumentException::class);
        InventoryIssueStrategyResolver::resolve('average');
    }
}
