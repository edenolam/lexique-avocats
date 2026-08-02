<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Notification\Manage\ManageUserNotifications;
use App\Domain\Notification\UserNotification;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class NotificationController
{
    public function __construct(private ManageUserNotifications $notifications)
    {
    }

    public function list(Request $request): Response
    {
        $unread = filter_var($request->query['unread_only'] ?? false, FILTER_VALIDATE_BOOL);

        return Response::json(['notifications' => array_map($this->serialize(...), $this->notifications->list($unread))]);
    }

    public function markAsRead(Request $request): Response
    {
        return Response::json(['notification' => $this->serialize($this->notifications->markAsRead($this->routeId($request)))]);
    }

    private function routeId(Request $request): int
    {
        $value = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new InvalidArgumentException('L’identifiant de la notification est invalide.');
        }
        return (int) $value;
    }

    /** @return array<string, mixed> */
    private function serialize(UserNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'appointment_id' => $notification->appointmentId,
            'type' => $notification->type,
            'title' => $notification->title,
            'message' => $notification->message,
            'read_at' => $notification->readAt?->format(DATE_ATOM),
            'created_at' => $notification->createdAt->format(DATE_ATOM),
        ];
    }
}
