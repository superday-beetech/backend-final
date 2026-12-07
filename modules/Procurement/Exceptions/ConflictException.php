<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

class ConflictException extends ProcurementException
{
    protected int $httpStatus = 409;
}
