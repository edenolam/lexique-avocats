<?php

declare(strict_types=1);

namespace App\Application\Notification\Manage;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Notification\Exception\NotificationNotFound;
use App\Application\Notification\Port\UserNotificationRepository;
use App\Domain\Notification\UserNotification;

final readonly class ManageUserNotifications
{
    public function __construct(private GetCurrentUser $currentUser, private UserNotificationRepository $notifications)
    {
    }

    /** @return list<UserNotification> */
    public function list(bool $unreadOnly): array
    {
        $user = $this->currentUser->execute();
        if ($user?->id === null) {
            throw new AccessDenied('Authentification requise.');
        }

        return $this->notifications->findForUser($user->id, $unreadOnly);
    }

    public function markAsRead(int $id): UserNotification
    {
        $user = $this->currentUser->execute();
        if ($user?->id === null) {
            throw new AccessDenied('Authentification requise.');
        }

        return $this->notifications->markAsRead($id, $user->id) ?? throw new NotificationNotFound();
    }
}
