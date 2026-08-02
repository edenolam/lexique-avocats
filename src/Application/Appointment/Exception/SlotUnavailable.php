<?php

declare(strict_types=1);

namespace App\Application\Appointment\Exception;

use DomainException;

final class SlotUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('Ce créneau n’est plus disponible.');
    }
}
