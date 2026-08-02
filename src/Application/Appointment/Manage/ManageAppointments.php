<?php

declare(strict_types=1);

namespace App\Application\Appointment\Manage;

use App\Application\Appointment\Book\BookAppointment;
use App\Application\Appointment\Exception\AppointmentNotFound;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Appointment\Appointment;
use App\Domain\Identity\Role;
use DateTimeImmutable;
use App\Application\Payment\Manage\ManagePayments;

final readonly class ManageAppointments
{
    public function __construct(
        private GetCurrentUser $currentUser,
        private LawyerProfileRepository $profiles,
        private AppointmentRepository $appointments,
        private BookAppointment $bookAppointment,
        private ManagePayments $payments,
    ) {
    }

    /** @return list<Appointment> */
    public function list(): array
    {
        $user = $this->currentUser->execute() ?? throw new AccessDenied('Authentification requise.');
        if ($user->id === null) {
            throw new AccessDenied();
        }
        if ($user->role === Role::Client) {
            return $this->appointments->findForUser($user->id, null);
        }
        if ($user->role === Role::Lawyer) {
            $profile = $this->profiles->findByUserId($user->id);
            return $profile === null ? [] : $this->appointments->findForUser($user->id, $profile->id);
        }
        throw new AccessDenied('Cette liste est réservée aux clients et aux avocats.');
    }

    public function cancel(int $id, string $reason): Appointment
    {
        $appointment = $this->authorized($id);

        $cancelled = $this->appointments->save($appointment->cancel($reason, new DateTimeImmutable()));
        $this->payments->refundForAppointment($id);

        return $cancelled;
    }

    public function reschedule(int $id, string $startAt): Appointment
    {
        $appointment = $this->authorized($id);
        $now = new DateTimeImmutable();
        $cancelled = $appointment->cancel('Rendez-vous reporté.', $now);
        $replacement = $this->bookAppointment->prepare(
            $appointment->clientUserId,
            $appointment->lawyerId,
            $appointment->serviceId,
            $appointment->mode->value,
            $startAt,
        );

        return $this->appointments->reschedule($cancelled, $replacement);
    }

    private function authorized(int $id): Appointment
    {
        $user = $this->currentUser->execute() ?? throw new AccessDenied('Authentification requise.');
        $appointment = $this->appointments->findById($id) ?? throw new AppointmentNotFound();
        if ($user->id === $appointment->clientUserId || $user->role === Role::Admin) {
            return $appointment;
        }
        if ($user->role === Role::Lawyer && $user->id !== null) {
            $profile = $this->profiles->findByUserId($user->id);
            if ($profile?->id === $appointment->lawyerId) {
                return $appointment;
            }
        }
        throw new AccessDenied('Ce rendez-vous ne vous appartient pas.');
    }
}
