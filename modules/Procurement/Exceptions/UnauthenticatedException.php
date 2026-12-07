<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

class UnauthenticatedException extends ProcurementException
{
    protected int $httpStatus = 401;
}
