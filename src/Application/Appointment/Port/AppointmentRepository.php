<?php

declare(strict_types=1);

namespace App\Application\Appointment\Port;

use App\Domain\Appointment\Appointment;
use DateTimeImmutable;

interface AppointmentRepository
{
    public function findById(int $id): ?Appointment;

    /** @return list<Appointment> */
    public function findForUser(int $userId, ?int $lawyerId): array;

    /** @return list<array{start_at: DateTimeImmutable, end_at: DateTimeImmutable}> */
    public function occupiedPeriods(int $lawyerId, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /** @throws \App\Application\Appointment\Exception\SlotUnavailable */
    public function book(Appointment $appointment): Appointment;

    public function save(Appointment $appointment): Appointment;

    public function reschedule(Appointment $cancelledAppointment, Appointment $replacement): Appointment;
}
