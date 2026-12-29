<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Core\Models;

use App\Models\SettingModel;
use Modules\Core\Models\OrganizationSettingModel;
use Modules\Core\Models\PlatformSettingModel;
use Modules\Core\Models\PlatformSettingModel;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class TenantSettingsDatabaseGroupTest extends TestCase
{
    public function testTenantSettingsModelsUsePrimaryDatabase(): void
    {
        foreach ([new SettingModel(), new OrganizationSettingModel(), new PlatformSettingModel()] as $model) {
            $reflection = new ReflectionClass($model);
            $property = $reflection->getProperty('DBGroup');

            self::assertSame('default', $property->getValue($model));
        }
    }
}
