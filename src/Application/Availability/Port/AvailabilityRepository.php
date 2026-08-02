<?php

declare(strict_types=1);

namespace App\Application\Availability\Port;

use App\Domain\Availability\AvailabilitySchedule;
use App\Domain\Availability\TimeOff;
use App\Domain\Availability\WeeklyAvailability;

interface AvailabilityRepository
{
    public function getForLawyer(int $lawyerId): AvailabilitySchedule;

    /** @param list<WeeklyAvailability> $rules */
    public function replaceWeeklyRules(int $lawyerId, string $timezone, array $rules): AvailabilitySchedule;

    public function addTimeOff(TimeOff $timeOff): TimeOff;

    public function removeTimeOff(int $id, int $lawyerId): bool;
}
