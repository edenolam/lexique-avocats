<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class SlotGenerator
{
    /** @return list<array{start_at: string, end_at: string}> */
    public function generate(
        AvailabilitySchedule $schedule,
        int $durationMinutes,
        string $fromDate,
        string $toDate,
        DateTimeImmutable $now,
    ): array {
        $timezone = new DateTimeZone($schedule->timezone);
        $from = self::date($fromDate, $timezone);
        $to = self::date($toDate, $timezone);
        if ($from > $to || $from->diff($to)->days > 31) {
            throw new InvalidArgumentException('La période doit être chronologique et limitée à 31 jours.');
        }

        $slots = [];
        for ($day = $from; $day <= $to; $day = $day->add(new DateInterval('P1D'))) {
            foreach ($schedule->weeklyRules as $rule) {
                if ((int) $day->format('N') !== $rule->weekday) {
                    continue;
                }
                $start = $day->setTime(intdiv($rule->startMinute, 60), $rule->startMinute % 60);
                $periodEnd = $day->setTime(intdiv($rule->endMinute, 60), $rule->endMinute % 60);
                while (($end = $start->add(new DateInterval('PT' . $durationMinutes . 'M'))) <= $periodEnd) {
                    if ($start > $now && !$this->overlapsTimeOff($start, $end, $schedule->timeOffPeriods)) {
                        $slots[] = ['start_at' => $start->format(DATE_ATOM), 'end_at' => $end->format(DATE_ATOM)];
                    }
                    $start = $end;
                }
            }
        }

        return $slots;
    }

    /** @param list<TimeOff> $periods */
    private function overlapsTimeOff(DateTimeImmutable $start, DateTimeImmutable $end, array $periods): bool
    {
        foreach ($periods as $period) {
            if ($start < $period->endAt && $period->startAt < $end) {
                return true;
            }
        }
        return false;
    }

    private static function date(string $date, DateTimeZone $timezone): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Les dates doivent respecter le format YYYY-MM-DD.');
        }
        return $parsed;
    }
}
