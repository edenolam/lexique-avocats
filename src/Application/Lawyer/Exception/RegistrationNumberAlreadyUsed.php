<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Exception;

use DomainException;

final class RegistrationNumberAlreadyUsed extends DomainException
{
    public function __construct()
    {
        parent::__construct('Ce numéro professionnel est déjà utilisé.');
    }
}
