<?php

declare(strict_types=1);

namespace App\Application\Notification\Port;

use App\Domain\Notification\UserNotification;

interface UserNotificationRepository
{
    /** @return list<UserNotification> */
    public function findForUser(int $userId, bool $unreadOnly = false): array;

    public function markAsRead(int $notificationId, int $userId): ?UserNotification;
}
