<?php

declare(strict_types=1);

namespace App\Application\Appointment\Book;

use App\Application\Appointment\Exception\SlotUnavailable;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Availability\Slots\GetAvailableSlots;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Service\Exception\ServiceNotFound;
use App\Application\Service\Port\ConsultationServiceRepository;
use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Domain\Identity\Role;
use App\Domain\Service\ConsultationMode;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class BookAppointment
{
    public function __construct(
        private GetCurrentUser $currentUser,
        private ConsultationServiceRepository $services,
        private GetAvailableSlots $availableSlots,
        private AppointmentRepository $appointments,
    ) {
    }

    public function execute(int $lawyerId, int $serviceId, string $mode, string $startAt): Appointment
    {
        $user = $this->currentUser->execute();
        if ($user === null || $user->role !== Role::Client || $user->id === null) {
            throw new AccessDenied('Un compte client connecté est requis.');
        }

        return $this->appointments->book($this->prepare($user->id, $lawyerId, $serviceId, $mode, $startAt));
    }

    public function prepare(int $clientUserId, int $lawyerId, int $serviceId, string $mode, string $startAt): Appointment
    {
        $service = $this->services->findById($serviceId) ?? throw new ServiceNotFound();
        if (!$service->active || $service->lawyerId !== $lawyerId) {
            throw new ServiceNotFound();
        }
        $appointmentMode = AppointmentMode::tryFrom($mode) ?? throw new InvalidArgumentException('Le mode du rendez-vous est invalide.');
        if (
            ($appointmentMode === AppointmentMode::Video && $service->mode === ConsultationMode::InPerson)
            || ($appointmentMode === AppointmentMode::InPerson && $service->mode === ConsultationMode::Video)
        ) {
            throw new InvalidArgumentException('La prestation ne permet pas ce mode de rendez-vous.');
        }
        try {
            $start = new DateTimeImmutable($startAt);
        } catch (\Exception) {
            throw new InvalidArgumentException('La date du rendez-vous doit être au format ISO 8601.');
        }
        $date = $start->format('Y-m-d');
        $slots = $this->availableSlots->execute($lawyerId, $serviceId, $date, $date);
        $matches = array_filter($slots, static fn (array $slot): bool => (new DateTimeImmutable($slot['start_at']))->getTimestamp() === $start->getTimestamp());
        if ($matches === []) {
            throw new SlotUnavailable();
        }
        $end = $start->add(new DateInterval('PT' . $service->durationMinutes . 'M'));

        return Appointment::book($clientUserId, $lawyerId, $serviceId, $appointmentMode, $start, $end, $service->priceCents);
    }
}
