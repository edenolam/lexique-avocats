<?php

declare(strict_types=1);

namespace App\Application\Identity\Exception;

use DomainException;

final class InvalidCredentials extends DomainException
{
    public function __construct()
    {
        parent::__construct('Identifiants invalides.');
    }
}
