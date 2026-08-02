<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Exception;

use DomainException;

final class AccessDenied extends DomainException
{
    public function __construct(string $message = 'Accès refusé.')
    {
        parent::__construct($message);
    }
}
