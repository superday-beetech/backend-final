<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

class NotFoundException extends ProcurementException
{
    protected int $httpStatus = 404;
}
