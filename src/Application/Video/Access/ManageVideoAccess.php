<?php

declare(strict_types=1);

namespace App\Application\Video\Access;

use App\Application\Appointment\Exception\AppointmentNotFound;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Video\Exception\VideoAccessDenied;
use App\Application\Video\Port\VideoAccessTokenSigner;
use App\Application\Video\Port\VideoRoomProvider;
use App\Application\Video\Port\VideoRoomRepository;
use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Domain\Appointment\AppointmentStatus;
use App\Domain\Identity\Role;
use App\Domain\Video\VideoRoom;

final readonly class ManageVideoAccess
{
    public function __construct(
        private GetCurrentUser $currentUser,
        private AppointmentRepository $appointments,
        private LawyerProfileRepository $profiles,
        private VideoRoomRepository $rooms,
        private VideoRoomProvider $provider,
        private VideoAccessTokenSigner $tokens,
        private Clock $clock,
    ) {
    }

    /** @return array{token: string, expires_at: string} */
    public function requestAccess(int $appointmentId): array
    {
        [$appointment, $userId] = $this->authorizedAppointment($appointmentId);
        $this->assertAccessWindow($appointment);
        $room = $this->rooms->findByAppointmentId($appointmentId)
            ?? $this->rooms->save($this->provider->createFor($appointment));
        $expiresAt = $appointment->endAt->modify('+30 minutes');

        return [
            'token' => $this->tokens->issue($appointmentId, $userId, $room->externalRoomId, $expiresAt),
            'expires_at' => $expiresAt->format(DATE_ATOM),
        ];
    }

    /** @return array{provider: string, room_id: string, appointment_id: int} */
    public function join(string $token): array
    {
        $claims = $this->tokens->verify($token);
        [$appointment, $userId] = $this->authorizedAppointment($claims['appointment_id']);
        if ($claims['user_id'] !== $userId) {
            throw new VideoAccessDenied();
        }
        $this->assertAccessWindow($appointment);
        $room = $this->rooms->findByAppointmentId($appointment->id ?? 0);
        if ($room === null || !hash_equals($room->externalRoomId, $claims['room_id'])) {
            throw new VideoAccessDenied();
        }

        return ['provider' => $room->provider, 'room_id' => $room->externalRoomId, 'appointment_id' => $appointment->id ?? 0];
    }

    /** @return array{Appointment, int} */
    private function authorizedAppointment(int $appointmentId): array
    {
        $user = $this->currentUser->execute() ?? throw new VideoAccessDenied('Authentification requise.');
        $appointment = $this->appointments->findById($appointmentId) ?? throw new AppointmentNotFound();
        $authorized = $user->id === $appointment->clientUserId;
        if ($user->role === Role::Lawyer && $user->id !== null) {
            $authorized = $this->profiles->findByUserId($user->id)?->id === $appointment->lawyerId;
        }
        if (!$authorized || $user->id === null) {
            throw new VideoAccessDenied();
        }
        if ($appointment->mode !== AppointmentMode::Video || $appointment->status !== AppointmentStatus::Confirmed) {
            throw new VideoAccessDenied('Ce rendez-vous ne permet pas la visioconférence.');
        }

        return [$appointment, $user->id];
    }

    private function assertAccessWindow(Appointment $appointment): void
    {
        $now = $this->clock->now();
        if ($now < $appointment->startAt->modify('-15 minutes') || $now > $appointment->endAt->modify('+30 minutes')) {
            throw new VideoAccessDenied('La salle est accessible 15 minutes avant et 30 minutes après le rendez-vous.');
        }
    }
}
