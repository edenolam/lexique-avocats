<?php

declare(strict_types=1);

namespace App\Application\Appointment\Exception;

use DomainException;

final class AppointmentNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('Rendez-vous introuvable.');
    }
}
