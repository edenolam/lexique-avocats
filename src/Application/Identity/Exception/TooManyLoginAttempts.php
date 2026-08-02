<?php

declare(strict_types=1);

namespace App\Application\Identity\Exception;

use RuntimeException;

final class TooManyLoginAttempts extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Trop de tentatives de connexion. Réessayez dans quelques minutes.');
    }
}
