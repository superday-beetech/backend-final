<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;

final class OrganizationAccessDeniedException extends RuntimeException
{
    public function __construct(string $message = 'Akses organisasi atau unit ditolak.')
    {
        parent::__construct($message, 403);
    }
}
