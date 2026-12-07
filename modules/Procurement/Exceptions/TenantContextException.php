<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

class TenantContextException extends ProcurementException
{
    protected int $httpStatus = 403;
}
