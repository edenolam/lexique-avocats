<?php

declare(strict_types=1);

namespace App\Domain\Appointment;

enum AppointmentMode: string
{
    case Video = 'video';
    case InPerson = 'in_person';
}
