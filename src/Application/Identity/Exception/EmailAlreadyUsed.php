<?php

declare(strict_types=1);

namespace App\Application\Identity\Exception;

use DomainException;

final class EmailAlreadyUsed extends DomainException
{
    public function __construct()
    {
        parent::__construct('Un compte utilise déjà cette adresse e-mail.');
    }
}
