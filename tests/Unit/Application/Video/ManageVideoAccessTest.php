<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Video;

use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Identity\Port\AuthenticatedSession;
use App\Application\Identity\Port\UserRepository;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Video\Access\ManageVideoAccess;
use App\Application\Video\Exception\VideoAccessDenied;
use App\Application\Video\Port\VideoRoomProvider;
use App\Application\Video\Port\VideoRoomRepository;
use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;
use App\Domain\Video\VideoRoom;
use App\Infrastructure\Video\Security\HmacVideoAccessTokenSigner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ManageVideoAccessTest extends TestCase
{
    public function testParticipantCanReceiveAndUseAnAccessTokenInsideTheWindow(): void
    {
        $service = $this->service(new DateTimeImmutable('2030-01-07T08:50:00+01:00'));

        $access = $service->requestAccess(50);
        $room = $service->join($access['token']);

        self::assertStringContainsString('.', $access['token']);
        self::assertSame('local', $room['provider']);
        self::assertSame('opaque-room', $room['room_id']);
    }

    public function testParticipantIsDeniedOutsideTheAccessWindow(): void
    {
        $service = $this->service(new DateTimeImmutable('2030-01-07T08:00:00+01:00'));
        $this->expectException(VideoAccessDenied::class);

        $service->requestAccess(50);
    }

    private function service(DateTimeImmutable $now): ManageVideoAccess
    {
        $user = User::reconstitute(10, new Email('client@example.com'), 'hash', Role::Client, new DateTimeImmutable('2029-01-01'));
        $users = $this->createStub(UserRepository::class);
        $users->method('findById')->willReturn($user);
        $session = $this->createStub(AuthenticatedSession::class);
        $session->method('userId')->willReturn(10);
        $appointment = Appointment::book(10, 20, 30, AppointmentMode::Video, new DateTimeImmutable('2030-01-07T09:00:00+01:00'), new DateTimeImmutable('2030-01-07T10:00:00+01:00'), 15_000)->withId(50);
        $appointments = $this->createStub(AppointmentRepository::class);
        $appointments->method('findById')->willReturn($appointment);
        $storedRoom = null;
        $rooms = $this->createStub(VideoRoomRepository::class);
        $rooms->method('findByAppointmentId')->willReturnCallback(static function () use (&$storedRoom): ?VideoRoom {
            return $storedRoom;
        });
        $rooms->method('save')->willReturnCallback(static function (VideoRoom $room) use (&$storedRoom): VideoRoom {
            $storedRoom = $room->withId(1);
            return $storedRoom;
        });
        $provider = $this->createStub(VideoRoomProvider::class);
        $provider->method('createFor')->willReturn(new VideoRoom(null, 50, 'local', 'opaque-room'));
        $clock = new readonly class ($now) implements Clock {
            public function __construct(private DateTimeImmutable $dateTime)
            {
            }
            public function now(): DateTimeImmutable
            {
                return $this->dateTime;
            }
        };

        return new ManageVideoAccess(
            new GetCurrentUser($users, $session),
            $appointments,
            $this->createStub(LawyerProfileRepository::class),
            $rooms,
            $provider,
            new HmacVideoAccessTokenSigner(str_repeat('s', 32)),
            $clock,
        );
    }
}
