<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Support;

use InvalidArgumentException;
use Modules\Inventory\Services\InventoryBalanceService;

/**
 * Maps persisted inventory issue policy values to the balance engine contract.
 */
final class InventoryIssueStrategyResolver
{
    public static function resolve(string $strategy): string
    {
        return match (strtolower(trim($strategy))) {
            'fifo' => InventoryBalanceService::METHOD_FIFO,
            'fefo' => InventoryBalanceService::METHOD_FEFO,
            'manual' => 'MANUAL',
            default => throw new InvalidArgumentException(
                'Strategi pengeluaran inventory tidak dikenal.'
            ),
        };
    }
}
