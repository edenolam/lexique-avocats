<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification\Delivery;

use App\Application\Notification\Port\NotificationSender;

final class ConsoleNotificationSender implements NotificationSender
{
    public function send(string $eventType, array $payload): void
    {
        fwrite(STDOUT, json_encode(['event_type' => $eventType, 'payload' => $payload], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }
}
