<?php

declare(strict_types=1);

namespace App\Application\Availability\Slots;

use App\Application\Availability\Port\AvailabilityRepository;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Lawyer\Profile\GetLawyerProfile;
use App\Application\Service\Exception\ServiceNotFound;
use App\Application\Service\Port\ConsultationServiceRepository;
use App\Domain\Availability\SlotGenerator;
use DateTimeImmutable;
use DateInterval;
use DateTimeZone;
use DomainException;

final readonly class GetAvailableSlots
{
    public function __construct(
        private GetLawyerProfile $getLawyerProfile,
        private ConsultationServiceRepository $services,
        private AvailabilityRepository $availability,
        private SlotGenerator $slotGenerator,
        private AppointmentRepository $appointments,
    ) {
    }

    /** @return list<array{start_at: string, end_at: string}> */
    public function execute(int $lawyerId, int $serviceId, string $from, string $to): array
    {
        $profile = $this->getLawyerProfile->execute($lawyerId);
        $service = $this->services->findById($serviceId) ?? throw new ServiceNotFound();
        if (!$service->active || $service->lawyerId !== $profile->id) {
            throw new ServiceNotFound();
        }
        if (($service->mode->allowsVideo() && !$profile->acceptsVideo) || ($service->mode->allowsInPerson() && !$profile->acceptsInPerson)) {
            throw new DomainException('Le mode de la prestation est incompatible avec la fiche avocat.');
        }

        $schedule = $this->availability->getForLawyer($lawyerId);
        $slots = $this->slotGenerator->generate(
            $schedule,
            $service->durationMinutes,
            $from,
            $to,
            new DateTimeImmutable(),
        );
        $timezone = new DateTimeZone($schedule->timezone);
        $periodStart = new DateTimeImmutable($from . ' 00:00:00', $timezone);
        $periodEnd = (new DateTimeImmutable($to . ' 00:00:00', $timezone))->add(new DateInterval('P1D'));
        $occupied = $this->appointments->occupiedPeriods($lawyerId, $periodStart, $periodEnd);

        return array_values(array_filter($slots, static function (array $slot) use ($occupied): bool {
            $start = new DateTimeImmutable($slot['start_at']);
            $end = new DateTimeImmutable($slot['end_at']);
            foreach ($occupied as $period) {
                if ($start < $period['end_at'] && $period['start_at'] < $end) {
                    return false;
                }
            }
            return true;
        }));
    }
}
