<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Core\Services;

use InvalidArgumentException;
use Modules\Core\Exceptions\OrganizationAccessDeniedException;
use Modules\Core\Services\OrganizationAccessPolicy;
use PHPUnit\Framework\TestCase;

final class OrganizationAccessPolicyTest extends TestCase
{
    public function testOrganizationScopeAddsMandatoryOrganizationPredicate(): void
    {
        $builder = new OrganizationAccessPolicyTestBuilder();

        (new OrganizationAccessPolicy())->applyOrganizationScope(
            $builder,
            'orders',
            17
        );

        self::assertSame(
            [['where', 'orders.organization_id', 17]],
            $builder->calls
        );
    }

    public function testUnitScopeIsStrictByDefault(): void
    {
        $builder = new OrganizationAccessPolicyTestBuilder();

        (new OrganizationAccessPolicy())->applyUnitScope(
            $builder,
            'orders',
            17,
            29
        );

        self::assertSame([
            ['where', 'orders.organization_id', 17],
            ['where', 'orders.organization_unit_id', 29],
        ], $builder->calls);
    }

    public function testSharedUnitScopeMustBeExplicitlyEnabled(): void
    {
        $builder = new OrganizationAccessPolicyTestBuilder();

        (new OrganizationAccessPolicy())->applyUnitScope(
            $builder,
            'items',
            17,
            29,
            true
        );

        self::assertSame([
            ['where', 'items.organization_id', 17],
            ['groupStart'],
            ['where', 'items.organization_unit_id', null],
            ['orWhere', 'items.organization_unit_id', 29],
            ['groupEnd'],
        ], $builder->calls);
    }


    public function testCrossOrganizationRequestIsRejected(): void
    {
        $this->expectException(OrganizationAccessDeniedException::class);

        (new OrganizationAccessPolicy())->assertOrganization([
            'organization' => ['id' => 17],
        ], 18);
    }

    public function testUnitMustBeAvailableAndCurrentlySelected(): void
    {
        $policy = new OrganizationAccessPolicy();
        $context = [
            'organization' => ['id' => 17],
            'unit' => ['id' => 29],
            'available_units' => [
                ['id' => 29],
                ['id' => 30],
            ],
        ];

        $policy->assertUnit($context, 29);

        $this->expectException(OrganizationAccessDeniedException::class);
        $policy->assertUnit($context, 30);
    }

    public function testInvalidTableAliasIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new OrganizationAccessPolicy())->applyOrganizationScope(
            new OrganizationAccessPolicyTestBuilder(),
            'orders; DROP TABLE users',
            17
        );
    }

    public function testInvalidOrganizationOrUnitIsRejected(): void
    {
        $policy = new OrganizationAccessPolicy();

        try {
            $policy->applyOrganizationScope(
                new OrganizationAccessPolicyTestBuilder(),
                'orders',
                0
            );
            self::fail('Expected invalid organization ID to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $policy->applyUnitScope(
            new OrganizationAccessPolicyTestBuilder(),
            'orders',
            17,
            0
        );
    }
}

/** Minimal query-builder spy for scope predicate tests. */
final class OrganizationAccessPolicyTestBuilder
{
    /** @var array<int, array<int, mixed>> */
    public array $calls = [];

    public function where(string $field, mixed $value): self
    {
        $this->calls[] = ['where', $field, $value];
        return $this;
    }

    public function orWhere(string $field, mixed $value): self
    {
        $this->calls[] = ['orWhere', $field, $value];
        return $this;
    }

    public function groupStart(): self
    {
        $this->calls[] = ['groupStart'];
        return $this;
    }

    public function groupEnd(): self
    {
        $this->calls[] = ['groupEnd'];
        return $this;
    }
}
