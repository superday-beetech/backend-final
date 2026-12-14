<?php

declare(strict_types=1);

namespace Modules\Accounting\Routers;

use App\Libraries\DynamicRouterBase;

final class DynamicRouter extends DynamicRouterBase
{
    protected string $moduleFolder = 'Accounting';

    protected string $moduleNamespace = 'Modules\\Accounting\\Controllers\\API\\V1';

    protected string $defaultController = 'AccountingApiController';
}
