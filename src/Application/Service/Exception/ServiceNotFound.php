<?php

declare(strict_types=1);

namespace App\Application\Service\Exception;

use DomainException;

final class ServiceNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('Prestation introuvable.');
    }
}
