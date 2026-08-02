<?php

declare(strict_types=1);

namespace App\Domain\Appointment;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;

final readonly class Appointment
{
    private function __construct(
        public ?int $id,
        public int $clientUserId,
        public int $lawyerId,
        public int $serviceId,
        public AppointmentMode $mode,
        public DateTimeImmutable $startAt,
        public DateTimeImmutable $endAt,
        public int $priceCents,
        public AppointmentStatus $status,
        public ?string $cancellationReason,
        public ?DateTimeImmutable $cancelledAt,
    ) {
        if ($startAt >= $endAt || $priceCents < 0) {
            throw new InvalidArgumentException('Les informations du rendez-vous sont invalides.');
        }
    }

    public static function book(
        int $clientUserId,
        int $lawyerId,
        int $serviceId,
        AppointmentMode $mode,
        DateTimeImmutable $startAt,
        DateTimeImmutable $endAt,
        int $priceCents,
    ): self {
        return new self(null, $clientUserId, $lawyerId, $serviceId, $mode, $startAt, $endAt, $priceCents, AppointmentStatus::Confirmed, null, null);
    }

    public static function reconstitute(
        int $id,
        int $clientUserId,
        int $lawyerId,
        int $serviceId,
        AppointmentMode $mode,
        DateTimeImmutable $startAt,
        DateTimeImmutable $endAt,
        int $priceCents,
        AppointmentStatus $status,
        ?string $cancellationReason,
        ?DateTimeImmutable $cancelledAt,
    ): self {
        return new self($id, $clientUserId, $lawyerId, $serviceId, $mode, $startAt, $endAt, $priceCents, $status, $cancellationReason, $cancelledAt);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->clientUserId, $this->lawyerId, $this->serviceId, $this->mode, $this->startAt, $this->endAt, $this->priceCents, $this->status, $this->cancellationReason, $this->cancelledAt);
    }

    public function cancel(string $reason, DateTimeImmutable $now): self
    {
        if ($this->status !== AppointmentStatus::Confirmed) {
            throw new DomainException('Seul un rendez-vous confirmé peut être annulé.');
        }
        if ($now >= $this->startAt) {
            throw new DomainException('Un rendez-vous commencé ne peut plus être annulé.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Le motif d’annulation est obligatoire.');
        }

        return new self($this->id, $this->clientUserId, $this->lawyerId, $this->serviceId, $this->mode, $this->startAt, $this->endAt, $this->priceCents, AppointmentStatus::Cancelled, trim($reason), $now);
    }
}
