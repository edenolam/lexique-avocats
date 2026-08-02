<?php

declare(strict_types=1);

namespace App\Domain\Notification;

use DateTimeImmutable;

final readonly class UserNotification
{
    public function __construct(
        public int $id,
        public int $recipientUserId,
        public int $appointmentId,
        public string $type,
        public string $title,
        public string $message,
        public ?DateTimeImmutable $readAt,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
