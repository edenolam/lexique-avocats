<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Exception;

use DomainException;

final class ProfileNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('Fiche avocat introuvable.');
    }
}
