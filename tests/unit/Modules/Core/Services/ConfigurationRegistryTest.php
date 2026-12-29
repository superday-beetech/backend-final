<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Core\Services;

use InvalidArgumentException;
use Modules\Core\Services\ConfigurationRegistry;
use PHPUnit\Framework\TestCase;

final class ConfigurationRegistryTest extends TestCase
{
    public function testExposesSupportedConfigurationContracts(): void
    {
        self::assertSame(
            ['string', 'integer', 'float', 'boolean', 'json'],
            ConfigurationRegistry::supportedTypes()
        );
        self::assertSame(
            ['global', 'organization', 'unit'],
            ConfigurationRegistry::supportedScopes()
        );
        self::assertSame(
            ['organization', 'unit'],
            ConfigurationRegistry::supportedTenantScopes()
        );
        self::assertSame(
            ['input', 'textarea', 'radio', 'checkbox', 'dropdown', 'timezones', 'file'],
            ConfigurationRegistry::supportedInputTypes()
        );
        self::assertSame(
            ['text', 'textarea', 'select', 'color', 'number', 'switch', 'checkbox', 'checkbox-group', 'radio', 'file', 'json'],
            ConfigurationRegistry::supportedFieldInputTypes()
        );
    }

    public function testNormalizesLegacyTypeAliases(): void
    {
        self::assertSame('boolean', ConfigurationRegistry::normalizeType('bool'));
        self::assertSame('integer', ConfigurationRegistry::normalizeType('int'));
        self::assertSame('float', ConfigurationRegistry::normalizeType('double'));
        self::assertSame('json', ConfigurationRegistry::normalizeType('array'));
        self::assertSame('string', ConfigurationRegistry::normalizeType('unknown'));
    }


    public function testParsesApiValuesUsingCanonicalTypes(): void
    {
        self::assertSame('sample', ConfigurationRegistry::parseValue('sample', 'string'));
        self::assertSame(42, ConfigurationRegistry::parseValue('42', 'integer'));
        self::assertSame(2.5, ConfigurationRegistry::parseValue('2.5', 'float'));
        self::assertTrue(ConfigurationRegistry::parseValue('yes', 'boolean'));
        self::assertFalse(ConfigurationRegistry::parseValue('off', 'boolean'));
        self::assertSame(['enabled' => true], ConfigurationRegistry::parseValue('{"enabled":true}', 'json'));
    }

    public function testRejectsInvalidApiValues(): void
    {
        try {
            ConfigurationRegistry::parseValue('not-an-int', 'integer');
            self::fail('Expected invalid integer to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(\JsonException::class);
        ConfigurationRegistry::parseValue('{invalid-json', 'json');
    }

    public function testResolvesStorageFromConfigurationScope(): void
    {
        $registry = new ConfigurationRegistry([
            'platform.locale' => [
                'type' => 'string',
                'scope' => 'global',
                'default' => 'id-ID',
            ],
            'inventory.costing_method' => [
                'type' => 'string',
                'scope' => 'organization',
                'options' => ['fifo', 'fefo', 'average'],
                'default' => 'fifo',
            ],
        ]);

        self::assertSame('settings', $registry->get('platform.locale')['store']);
        self::assertSame('tbl_settings', $registry->get('inventory.costing_method')['store']);
    }


    public function testResolvesScopedOverridesInPriorityOrder(): void
    {
        $registry = new ConfigurationRegistry([
            'platform.locale' => [
                'type' => 'string',
                'scope' => 'global',
                'default' => 'id-ID',
            ],
            'inventory.costing_method' => [
                'type' => 'string',
                'scope' => 'organization',
                'default' => 'fifo',
                'options' => ['fifo', 'fefo', 'average'],
            ],
            'pos.receipt_template' => [
                'type' => 'string',
                'scope' => 'unit',
                'default' => 'standard',
            ],
        ]);
        $resolver = new \Modules\Core\Services\ConfigurationResolver($registry);

        self::assertSame('id-ID', $resolver->resolve('platform.locale', [
            'global' => 'id-ID',
            'organization' => 'en-US',
        ]));
        self::assertSame('average', $resolver->resolve('inventory.costing_method', [
            'global' => 'fifo',
            'organization' => 'average',
            'unit' => 'fefo',
        ]));
        self::assertSame('unit-template', $resolver->resolve('pos.receipt_template', [
            'global' => 'standard',
            'organization' => 'organization-template',
            'unit' => 'unit-template',
        ]));
        self::assertSame('fifo', $resolver->resolve('inventory.costing_method', [
            'global' => 'fifo',
        ]));
    }

    public function testRejectsStorageThatDoesNotMatchScope(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ConfigurationRegistry([
            'inventory.costing_method' => [
                'type' => 'string',
                'scope' => 'organization',
                'store' => 'settings',
            ],
        ]);
    }

    public function testValidatesTypeOptionsAndNumericBounds(): void
    {
        $registry = new ConfigurationRegistry([
            'inventory.reorder_point' => [
                'type' => 'integer',
                'scope' => 'organization',
                'default' => 5,
                'min' => 0,
                'max' => 100,
            ],
            'inventory.costing_method' => [
                'type' => 'string',
                'scope' => 'organization',
                'default' => 'fifo',
                'options' => ['fifo', 'fefo', 'average'],
            ],
        ]);

        self::assertSame(10, $registry->validateValue('inventory.reorder_point', 10));
        self::assertSame('fefo', $registry->validateValue('inventory.costing_method', 'fefo'));

        try {
            $registry->validateValue('inventory.reorder_point', 101);
            self::fail('Expected out-of-range value to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $registry->validateValue('inventory.costing_method', 'weighted-average');
    }

    public function testRejectsInvalidDefinitionDefaults(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ConfigurationRegistry([
            'inventory.reorder_point' => [
                'type' => 'integer',
                'scope' => 'organization',
                'default' => 'five',
            ],
        ]);
    }
}
