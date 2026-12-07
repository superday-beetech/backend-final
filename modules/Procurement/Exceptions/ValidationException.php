<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

class ValidationException extends ProcurementException
{
    protected int $httpStatus = 422;
}
