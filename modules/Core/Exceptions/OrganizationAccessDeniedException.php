<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use Modules\Core\Exceptions\DomainException;

final class OrganizationAccessDeniedException extends DomainException
{
    public function __construct(string $message = 'Akses organisasi atau unit ditolak.')
    {
        parent::__construct($message, 403);
    }
}
