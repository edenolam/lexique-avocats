<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use InvalidArgumentException;

final readonly class WeeklyAvailability
{
    private function __construct(
        public int $weekday,
        public string $startTime,
        public string $endTime,
        public int $startMinute,
        public int $endMinute,
    ) {
    }

    public static function create(int $weekday, string $startTime, string $endTime): self
    {
        if ($weekday < 1 || $weekday > 7) {
            throw new InvalidArgumentException('Le jour de la semaine doit être compris entre 1 et 7.');
        }
        $startMinute = self::minutes($startTime);
        $endMinute = self::minutes($endTime);
        if ($startMinute >= $endMinute) {
            throw new InvalidArgumentException('L’heure de fin doit être postérieure à l’heure de début.');
        }

        return new self($weekday, $startTime, $endTime, $startMinute, $endMinute);
    }

    private static function minutes(string $time): int
    {
        if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $time, $matches) !== 1) {
            throw new InvalidArgumentException('Une heure doit respecter le format HH:MM.');
        }

        return (int) $matches[1] * 60 + (int) $matches[2];
    }
}
