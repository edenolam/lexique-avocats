<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class TimeOff
{
    public function __construct(
        public ?int $id,
        public int $lawyerId,
        public DateTimeImmutable $startAt,
        public DateTimeImmutable $endAt,
        public ?string $reason,
    ) {
        if ($startAt >= $endAt) {
            throw new InvalidArgumentException('La fin de l’absence doit être postérieure à son début.');
        }
    }

    public function withId(int $id): self
    {
        return new self($id, $this->lawyerId, $this->startAt, $this->endAt, $this->reason);
    }
}
