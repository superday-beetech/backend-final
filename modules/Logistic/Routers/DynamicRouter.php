<?php

declare(strict_types=1);

namespace Modules\Logistic\Routers;

use App\Libraries\DynamicRouterBase;

class DynamicRouter extends DynamicRouterBase
{
    protected string $moduleFolder = 'Logistic';

    protected string $moduleNamespace = 'Modules\\Logistic\\Controllers\\API\\V1';

    protected string $defaultController = 'LogisticApiController';

    protected array $customActions = [
        'SalesFulfillmentDeliveryApiController' => ['create', 'show', 'ship', 'deliver', 'cancel'],
    ];

    protected array $requiredRoles = [];

    protected array $requiredPermissions = [];

}
