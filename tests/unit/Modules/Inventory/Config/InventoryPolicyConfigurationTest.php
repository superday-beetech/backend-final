<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Inventory\Config;

use InvalidArgumentException;
use Modules\Core\Services\ConfigurationRegistry;
use Modules\Inventory\Config\InventoryPolicyConfiguration;
use PHPUnit\Framework\TestCase;

final class InventoryPolicyConfigurationTest extends TestCase
{
    public function testInventoryPoliciesHaveCentralDefaultsAndAllowedValues(): void
    {
        $registry = InventoryPolicyConfiguration::registry();

        self::assertSame('lot', $registry->get('inventory.tracking_method')['default']);
        self::assertSame(['none', 'lot', 'serial'], $registry->get('inventory.tracking_method')['options']);
        self::assertSame(['fifo', 'fefo', 'manual'], $registry->get('inventory.issue_strategy')['options']);
        self::assertSame(['fifo', 'weighted_average'], $registry->get('inventory.costing_method')['options']);
        self::assertFalse($registry->get('inventory.requires_expiry')['default']);
        self::assertFalse($registry->get('inventory.allow_negative_stock')['default']);
        self::assertTrue($registry->get('inventory.stock_managed')['default']);
    }

    public function testStoredBooleanValuesAreParsedAndValidatedCanonically(): void
    {
        $registry = InventoryPolicyConfiguration::registry();

        self::assertFalse($registry->validateValue(
            'inventory.allow_negative_stock',
            ConfigurationRegistry::parseValue('0', 'boolean')
        ));
        self::assertTrue($registry->validateValue(
            'inventory.stock_managed',
            ConfigurationRegistry::parseValue('1', 'boolean')
        ));
    }

    public function testUnsupportedPolicyOptionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InventoryPolicyConfiguration::registry()->validateValue(
            'inventory.costing_method',
            'average'
        );
    }
}
