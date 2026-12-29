<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Core\Models;

use App\Models\SettingModel;
use Modules\Core\Models\OrganizationSettingModel;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class TenantSettingsDatabaseGroupTest extends TestCase
{
    public function testTenantSettingsModelsUseAppsDatabase(): void
    {
        foreach ([new SettingModel(), new OrganizationSettingModel()] as $model) {
            $reflection = new ReflectionClass($model);
            $property = $reflection->getProperty('DBGroup');

            self::assertSame('apps', $property->getValue($model));
        }
    }
}
