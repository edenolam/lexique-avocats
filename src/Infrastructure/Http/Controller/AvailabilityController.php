<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Availability\Manage\ManageAvailability;
use App\Application\Availability\Slots\GetAvailableSlots;
use App\Domain\Availability\AvailabilitySchedule;
use App\Domain\Availability\TimeOff;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class AvailabilityController
{
    public function __construct(
        private ManageAvailability $manageAvailability,
        private GetAvailableSlots $getAvailableSlots,
    ) {
    }

    public function replaceWeekly(Request $request): Response
    {
        return Response::json(['availability' => $this->serializeSchedule($this->manageAvailability->replaceWeekly($request->parsedBody))]);
    }

    public function showMine(Request $request): Response
    {
        return Response::json(['availability' => $this->serializeSchedule($this->manageAvailability->get())]);
    }

    public function addTimeOff(Request $request): Response
    {
        return Response::json(['time_off' => $this->serializeTimeOff($this->manageAvailability->addTimeOff($request->parsedBody))], 201);
    }

    public function removeTimeOff(Request $request): Response
    {
        $this->manageAvailability->removeTimeOff($this->routeId($request));

        return new Response(status: 204);
    }

    public function slots(Request $request): Response
    {
        $serviceId = $this->requiredQueryInt($request, 'service_id');
        $from = $this->requiredQueryString($request, 'from');
        $to = $this->requiredQueryString($request, 'to');

        return Response::json([
            'slots' => $this->getAvailableSlots->execute($this->routeId($request), $serviceId, $from, $to),
            'timezone_notice' => 'Les horaires incluent leur décalage UTC.',
        ]);
    }

    /** @return array<string, mixed> */
    private function serializeSchedule(AvailabilitySchedule $schedule): array
    {
        return [
            'timezone' => $schedule->timezone,
            'rules' => array_map(static fn ($rule): array => [
                'weekday' => $rule->weekday,
                'start_time' => $rule->startTime,
                'end_time' => $rule->endTime,
            ], $schedule->weeklyRules),
            'time_off_periods' => array_map($this->serializeTimeOff(...), $schedule->timeOffPeriods),
        ];
    }

    /** @return array<string, mixed> */
    private function serializeTimeOff(TimeOff $timeOff): array
    {
        return [
            'id' => $timeOff->id,
            'start_at' => $timeOff->startAt->format(DATE_ATOM),
            'end_at' => $timeOff->endAt->format(DATE_ATOM),
            'reason' => $timeOff->reason,
        ];
    }

    private function routeId(Request $request): int
    {
        $value = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new InvalidArgumentException('L’identifiant est invalide.');
        }
        return (int) $value;
    }

    private function requiredQueryString(Request $request, string $key): string
    {
        $value = $request->query[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException(sprintf('Le paramètre « %s » est obligatoire.', $key));
        }
        return $value;
    }

    private function requiredQueryInt(Request $request, string $key): int
    {
        $value = filter_var($this->requiredQueryString($request, $key), FILTER_VALIDATE_INT);
        if ($value === false || $value <= 0) {
            throw new InvalidArgumentException(sprintf('Le paramètre « %s » doit être un entier positif.', $key));
        }
        return $value;
    }
}
