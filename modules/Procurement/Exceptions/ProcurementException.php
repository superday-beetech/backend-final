<?php

declare(strict_types=1);

namespace Modules\Procurement\Exceptions;

use RuntimeException;

/**
 * Base exception domain Procurement.
 * Pesan exception turunan ini AMAN ditampilkan ke client.
 * Exception lain (DB error, bug, dll.) selalu dijawab 500 generik.
 */
class ProcurementException extends RuntimeException
{
    protected int $httpStatus = 422;

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
