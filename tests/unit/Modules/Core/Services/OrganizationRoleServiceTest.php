<?php

declare(strict_types=1);

namespace Tests\\Unit\\Modules\\Core\\Services;

use Modules\\Core\\Services\\OrganizationRoleService;
use PHPUnit\\Framework\\TestCase;
use ReflectionMethod;

final class OrganizationRoleServiceTest extends TestCase
{
    public function testNormalizesPositiveIntegerIds(): void
    {
        $service = new OrganizationRoleService();
        $method = new ReflectionMethod($service, 'normalizePositiveIds');

        self::assertSame([1, 24], $method->invoke($service, [1, '24'], 'role'));
    }

    public function testRejectsFloatIdsInsteadOfTruncatingThem(): void
    {
        $this->expectException(\\Modules\\Core\\Exceptions\\DomainException::class);

        $service = new OrganizationRoleService();
        (new ReflectionMethod($service, 'normalizePositiveIds'))
            ->invoke($service, [1.5], 'permission');
    }

    public function testRejectsNonNumericIds(): void
    {
        $this->expectException(\\Modules\\Core\\Exceptions\\DomainException::class);

        $service = new OrganizationRoleService();
        (new ReflectionMethod($service, 'normalizePositiveIds'))
            ->invoke($service, ['abc'], 'role');
    }

    public function testRejectsDuplicateIds(): void
    {
        $this->expectException(\\Modules\\Core\\Exceptions\\DomainException::class);

        $service = new OrganizationRoleService();
        (new ReflectionMethod($service, 'normalizePositiveIds'))
            ->invoke($service, [7, '7'], 'permission');
    }

    public function testRejectsZeroAndNegativeIds(): void
    {
        $this->expectException(\\Modules\\Core\\Exceptions\\DomainException::class);

        $service = new OrganizationRoleService();
        (new ReflectionMethod($service, 'normalizePositiveIds'))
            ->invoke($service, [0], 'role');
    }
}
