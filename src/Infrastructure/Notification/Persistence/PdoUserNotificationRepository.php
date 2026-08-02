<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification\Persistence;

use App\Application\Notification\Port\UserNotificationRepository;
use App\Domain\Notification\UserNotification;
use DateTimeImmutable;
use PDO;

final readonly class PdoUserNotificationRepository implements UserNotificationRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function findForUser(int $userId, bool $unreadOnly = false): array
    {
        $sql = 'SELECT * FROM user_notifications WHERE recipient_user_id = :user_id';
        if ($unreadOnly) {
            $sql .= ' AND read_at IS NULL';
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';
        $statement = $this->connection->prepare($sql);
        $statement->execute(['user_id' => $userId]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    public function markAsRead(int $notificationId, int $userId): ?UserNotification
    {
        $statement = $this->connection->prepare('UPDATE user_notifications SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP) WHERE id = :id AND recipient_user_id = :user_id');
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
        $statement = $this->connection->prepare('SELECT * FROM user_notifications WHERE id = :id AND recipient_user_id = :user_id');
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): UserNotification
    {
        return new UserNotification(
            (int) $row['id'],
            (int) $row['recipient_user_id'],
            (int) $row['appointment_id'],
            (string) $row['type'],
            (string) $row['title'],
            (string) $row['message'],
            $row['read_at'] === null ? null : new DateTimeImmutable((string) $row['read_at']),
            new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
