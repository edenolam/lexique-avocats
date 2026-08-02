<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Video;

use App\Domain\Video\VideoRoom;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Video\Persistence\PdoVideoRoomRepository;
use PHPUnit\Framework\TestCase;

final class PdoVideoRoomRepositoryTest extends TestCase
{
    public function testItPersistsOneRoomPerAppointment(): void
    {
        $connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $connection->exec('CREATE TABLE video_rooms (id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, provider VARCHAR(50) NOT NULL, external_room_id VARCHAR(255) NOT NULL UNIQUE, created_at DATETIME)');
        $repository = new PdoVideoRoomRepository($connection);

        $saved = $repository->save(new VideoRoom(null, 42, 'local', 'opaque-room-id'));
        $same = $repository->save(new VideoRoom(null, 42, 'local', 'another-room-id'));

        self::assertNotNull($saved->id);
        self::assertSame($saved->id, $same->id);
        self::assertSame('opaque-room-id', $repository->findByAppointmentId(42)?->externalRoomId);
    }
}
