<?php

declare(strict_types=1);

namespace App\Application\Notification\Port;

interface NotificationOutboxRepository
{
    /** @return list<array{id: int, event_type: string, payload: array<string, mixed>}> */
    public function claimPending(int $limit): array;

    public function markProcessed(int $id): void;

    public function markFailed(int $id, string $error): void;
}
