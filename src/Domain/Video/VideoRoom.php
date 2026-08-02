<?php

declare(strict_types=1);

namespace App\Domain\Video;

final readonly class VideoRoom
{
    public function __construct(
        public ?int $id,
        public int $appointmentId,
        public string $provider,
        public string $externalRoomId,
    ) {
    }

    public function withId(int $id): self
    {
        return new self($id, $this->appointmentId, $this->provider, $this->externalRoomId);
    }
}
