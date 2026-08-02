<?php

declare(strict_types=1);

namespace App\Application\Notification\Dispatch;

use App\Application\Notification\Port\NotificationOutboxRepository;
use App\Application\Notification\Port\NotificationSender;
use Throwable;

final readonly class DispatchPendingNotifications
{
    public function __construct(private NotificationOutboxRepository $outbox, private NotificationSender $sender)
    {
    }

    public function execute(int $limit = 50): int
    {
        $processed = 0;
        foreach ($this->outbox->claimPending($limit) as $event) {
            try {
                $this->sender->send($event['event_type'], $event['payload']);
                $this->outbox->markProcessed($event['id']);
                $processed++;
            } catch (Throwable $exception) {
                $this->outbox->markFailed($event['id'], $exception->getMessage());
            }
        }

        return $processed;
    }
}
