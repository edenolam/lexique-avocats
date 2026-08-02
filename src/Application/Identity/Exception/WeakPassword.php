<?php

declare(strict_types=1);

namespace App\Application\Identity\Exception;

use DomainException;

final class WeakPassword extends DomainException
{
    public function __construct()
    {
        parent::__construct('Le mot de passe doit contenir au moins 12 caractères, une minuscule, une majuscule et un chiffre.');
    }
}
