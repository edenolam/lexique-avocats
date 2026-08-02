<?php

declare(strict_types=1);

namespace App\Application\Availability\Manage;

use App\Application\Availability\Port\AvailabilityRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Availability\AvailabilitySchedule;
use App\Domain\Availability\TimeOff;
use App\Domain\Availability\WeeklyAvailability;
use App\Domain\Identity\Role;
use App\Domain\Lawyer\LawyerProfile;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ManageAvailability
{
    public function __construct(
        private GetCurrentUser $currentUser,
        private LawyerProfileRepository $profiles,
        private AvailabilityRepository $availability,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function replaceWeekly(array $data): AvailabilitySchedule
    {
        $profile = $this->ownedProfile();
        $timezone = $data['timezone'] ?? null;
        $rawRules = $data['rules'] ?? null;
        if (!is_string($timezone) || !is_array($rawRules)) {
            throw new InvalidArgumentException('Le fuseau horaire et les plages hebdomadaires sont obligatoires.');
        }
        $rules = array_map(static function (mixed $rule): WeeklyAvailability {
            if (!is_array($rule) || !is_int($rule['weekday'] ?? null) || !is_string($rule['start_time'] ?? null) || !is_string($rule['end_time'] ?? null)) {
                throw new InvalidArgumentException('Une plage horaire est invalide.');
            }
            return WeeklyAvailability::create($rule['weekday'], $rule['start_time'], $rule['end_time']);
        }, array_values($rawRules));
        $schedule = new AvailabilitySchedule($profile->id ?? 0, $timezone, $rules, []);

        return $this->availability->replaceWeeklyRules($schedule->lawyerId, $schedule->timezone, $schedule->weeklyRules);
    }

    /** @param array<string, mixed> $data */
    public function addTimeOff(array $data): TimeOff
    {
        $profile = $this->ownedProfile();
        $start = $data['start_at'] ?? null;
        $end = $data['end_at'] ?? null;
        $reason = $data['reason'] ?? null;
        if (!is_string($start) || !is_string($end) || ($reason !== null && !is_string($reason))) {
            throw new InvalidArgumentException('La période d’absence est invalide.');
        }
        try {
            $startAt = new DateTimeImmutable($start);
            $endAt = new DateTimeImmutable($end);
        } catch (\Exception) {
            throw new InvalidArgumentException('Les dates de l’absence doivent être au format ISO 8601.');
        }

        return $this->availability->addTimeOff(new TimeOff(null, $profile->id ?? 0, $startAt, $endAt, $reason));
    }

    public function removeTimeOff(int $id): void
    {
        $profile = $this->ownedProfile();
        if (!$this->availability->removeTimeOff($id, $profile->id ?? 0)) {
            throw new InvalidArgumentException('Période d’absence introuvable.');
        }
    }

    public function get(): AvailabilitySchedule
    {
        $profile = $this->ownedProfile();

        return $this->availability->getForLawyer($profile->id ?? 0);
    }

    private function ownedProfile(): LawyerProfile
    {
        $user = $this->currentUser->execute();
        if ($user === null || $user->role !== Role::Lawyer || $user->id === null) {
            throw new AccessDenied('Un compte avocat connecté est requis.');
        }

        return $this->profiles->findByUserId($user->id) ?? throw new ProfileNotFound();
    }
}
