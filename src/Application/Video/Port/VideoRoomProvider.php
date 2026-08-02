<?php

declare(strict_types=1);

namespace App\Application\Video\Port;

use App\Domain\Appointment\Appointment;
use App\Domain\Video\VideoRoom;

interface VideoRoomProvider
{
    public function createFor(Appointment $appointment): VideoRoom;
}
