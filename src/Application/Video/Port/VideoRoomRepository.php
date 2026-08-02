<?php

declare(strict_types=1);

namespace App\Application\Video\Port;

use App\Domain\Video\VideoRoom;

interface VideoRoomRepository
{
    public function findByAppointmentId(int $appointmentId): ?VideoRoom;
    public function save(VideoRoom $room): VideoRoom;
}
