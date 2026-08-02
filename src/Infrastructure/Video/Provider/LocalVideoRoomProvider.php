<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Provider;

use App\Application\Video\Port\VideoRoomProvider;
use App\Domain\Appointment\Appointment;
use App\Domain\Video\VideoRoom;

final class LocalVideoRoomProvider implements VideoRoomProvider
{
    public function createFor(Appointment $appointment): VideoRoom
    {
        return new VideoRoom(
            null,
            $appointment->id ?? throw new \LogicException('Rendez-vous non persisté.'),
            'local',
            bin2hex(random_bytes(24)),
        );
    }
}
