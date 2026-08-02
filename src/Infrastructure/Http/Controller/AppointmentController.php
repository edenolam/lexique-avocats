<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Appointment\Book\BookAppointment;
use App\Application\Appointment\Manage\ManageAppointments;
use App\Domain\Appointment\Appointment;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;
use DateTimeZone;

final readonly class AppointmentController
{
    public function __construct(
        private BookAppointment $bookAppointment,
        private ManageAppointments $manageAppointments,
    ) {
    }

    public function book(Request $request): Response
    {
        return Response::json(['appointment' => $this->serialize($this->bookAppointment->execute(
            $this->bodyInt($request, 'lawyer_id'),
            $this->bodyInt($request, 'service_id'),
            $this->bodyString($request, 'mode'),
            $this->bodyString($request, 'start_at'),
        ))], 201);
    }

    public function list(Request $request): Response
    {
        return Response::json(['appointments' => array_map($this->serialize(...), $this->manageAppointments->list())]);
    }

    public function cancel(Request $request): Response
    {
        return Response::json(['appointment' => $this->serialize($this->manageAppointments->cancel(
            $this->routeId($request),
            $this->bodyString($request, 'reason'),
        ))]);
    }

    public function reschedule(Request $request): Response
    {
        return Response::json(['appointment' => $this->serialize($this->manageAppointments->reschedule(
            $this->routeId($request),
            $this->bodyString($request, 'start_at'),
        ))]);
    }

    /** @return array<string, mixed> */
    private function serialize(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'client_user_id' => $appointment->clientUserId,
            'lawyer_id' => $appointment->lawyerId,
            'service_id' => $appointment->serviceId,
            'mode' => $appointment->mode->value,
            'start_at' => $appointment->startAt->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
            'end_at' => $appointment->endAt->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
            'price_cents' => $appointment->priceCents,
            'currency' => 'EUR',
            'status' => $appointment->status->value,
            'cancellation_reason' => $appointment->cancellationReason,
        ];
    }

    private function routeId(Request $request): int
    {
        $value = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new InvalidArgumentException('L’identifiant du rendez-vous est invalide.');
        }
        return (int) $value;
    }

    private function bodyInt(Request $request, string $key): int
    {
        $value = $request->parsedBody[$key] ?? null;
        if (!is_int($value) || $value <= 0) {
            throw new InvalidArgumentException(sprintf('Le champ « %s » doit être un entier positif.', $key));
        }
        return $value;
    }

    private function bodyString(Request $request, string $key): string
    {
        $value = $request->parsedBody[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Le champ « %s » est obligatoire.', $key));
        }
        return $value;
    }
}
