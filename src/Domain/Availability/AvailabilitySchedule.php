<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use DateTimeZone;
use InvalidArgumentException;

final readonly class AvailabilitySchedule
{
    /**
     * @param list<WeeklyAvailability> $weeklyRules
     * @param list<TimeOff> $timeOffPeriods
     */
    public function __construct(
        public int $lawyerId,
        public string $timezone,
        public array $weeklyRules,
        public array $timeOffPeriods,
    ) {
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('Le fuseau horaire est invalide.');
        }
        self::assertRulesDoNotOverlap($weeklyRules);
    }

    /** @param list<WeeklyAvailability> $rules */
    private static function assertRulesDoNotOverlap(array $rules): void
    {
        foreach ($rules as $index => $rule) {
            foreach (array_slice($rules, $index + 1) as $other) {
                if ($rule->weekday === $other->weekday && $rule->startMinute < $other->endMinute && $other->startMinute < $rule->endMinute) {
                    throw new InvalidArgumentException('Deux plages horaires ne peuvent pas se chevaucher.');
                }
            }
        }
    }
}
