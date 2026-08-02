<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Appointment;

use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Domain\Appointment\AppointmentStatus;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

final class AppointmentTest extends TestCase
{
    public function testItBooksAndCancelsAFutureAppointment(): void
    {
        $appointment = Appointment::book(1, 2, 3, AppointmentMode::Video, new DateTimeImmutable('2030-01-07T09:00:00+01:00'), new DateTimeImmutable('2030-01-07T10:00:00+01:00'), 15_000);

        $cancelled = $appointment->cancel('Indisponibilité du client', new DateTimeImmutable('2030-01-06'));

        self::assertSame(AppointmentStatus::Cancelled, $cancelled->status);
        self::assertSame('Indisponibilité du client', $cancelled->cancellationReason);
    }

    public function testItCannotCancelAnAppointmentAfterItStarts(): void
    {
        $appointment = Appointment::book(1, 2, 3, AppointmentMode::InPerson, new DateTimeImmutable('2030-01-07T09:00:00+01:00'), new DateTimeImmutable('2030-01-07T10:00:00+01:00'), 15_000);
        $this->expectException(DomainException::class);

        $appointment->cancel('Trop tard', new DateTimeImmutable('2030-01-07T09:00:00+01:00'));
    }
}
