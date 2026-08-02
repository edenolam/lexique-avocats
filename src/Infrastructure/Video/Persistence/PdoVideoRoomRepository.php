<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Persistence;

use App\Application\Video\Port\VideoRoomRepository;
use App\Domain\Video\VideoRoom;
use PDO;
use PDOException;

final readonly class PdoVideoRoomRepository implements VideoRoomRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function findByAppointmentId(int $appointmentId): ?VideoRoom
    {
        $statement = $this->connection->prepare('SELECT id, appointment_id, provider, external_room_id FROM video_rooms WHERE appointment_id = :appointment_id');
        $statement->execute(['appointment_id' => $appointmentId]);
        $row = $statement->fetch();

        return $row === false ? null : new VideoRoom((int) $row['id'], (int) $row['appointment_id'], (string) $row['provider'], (string) $row['external_room_id']);
    }

    public function save(VideoRoom $room): VideoRoom
    {
        try {
            $statement = $this->connection->prepare('INSERT INTO video_rooms (appointment_id, provider, external_room_id) VALUES (:appointment_id, :provider, :external_room_id)');
            $statement->execute(['appointment_id' => $room->appointmentId, 'provider' => $room->provider, 'external_room_id' => $room->externalRoomId]);

            return $room->withId((int) $this->connection->lastInsertId());
        } catch (PDOException $exception) {
            return $this->findByAppointmentId($room->appointmentId) ?? throw $exception;
        }
    }
}
