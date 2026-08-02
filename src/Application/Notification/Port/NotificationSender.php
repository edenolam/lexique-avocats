<?php

declare(strict_types=1);

namespace App\Application\Notification\Port;

interface NotificationSender
{
    /** @param array<string, mixed> $payload */
    public function send(string $eventType, array $payload): void;
}
