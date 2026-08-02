<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Availability;

use App\Domain\Availability\AvailabilitySchedule;
use App\Domain\Availability\SlotGenerator;
use App\Domain\Availability\TimeOff;
use App\Domain\Availability\WeeklyAvailability;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class SlotGeneratorTest extends TestCase
{
    public function testItGeneratesSlotsAndExcludesTimeOff(): void
    {
        $timezone = new DateTimeZone('Europe/Paris');
        $date = new DateTimeImmutable('2030-01-07', $timezone);
        $schedule = new AvailabilitySchedule(1, 'Europe/Paris', [
            WeeklyAvailability::create((int) $date->format('N'), '09:00', '11:00'),
        ], [
            new TimeOff(null, 1, new DateTimeImmutable('2030-01-07T09:30:00+01:00'), new DateTimeImmutable('2030-01-07T10:00:00+01:00'), null),
        ]);

        $slots = (new SlotGenerator())->generate($schedule, 30, '2030-01-07', '2030-01-07', new DateTimeImmutable('2029-01-01'));

        self::assertCount(3, $slots);
        self::assertSame('2030-01-07T09:00:00+01:00', $slots[0]['start_at']);
        self::assertSame('2030-01-07T10:00:00+01:00', $slots[1]['start_at']);
    }

    public function testItRejectsOverlappingWeeklyRules(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AvailabilitySchedule(1, 'Europe/Paris', [
            WeeklyAvailability::create(1, '09:00', '12:00'),
            WeeklyAvailability::create(1, '11:00', '13:00'),
        ], []);
    }
}
