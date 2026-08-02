<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Security;

use RuntimeException;

final class InvalidCsrfToken extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Jeton CSRF absent ou invalide.');
    }
}
