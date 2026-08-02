<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Notification;

use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Notification\Persistence\PdoUserNotificationRepository;
use PHPUnit\Framework\TestCase;

final class PdoUserNotificationRepositoryTest extends TestCase
{
    public function testItListsAndMarksOnlyTheOwnersNotificationAsRead(): void
    {
        $connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $connection->exec('CREATE TABLE user_notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, recipient_user_id INTEGER NOT NULL,
            appointment_id INTEGER NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(150) NOT NULL,
            message TEXT NOT NULL, read_at DATETIME, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $connection->exec("INSERT INTO user_notifications (recipient_user_id, appointment_id, type, title, message) VALUES
            (1, 10, 'appointment_confirmed', 'Confirmé', 'Message'),
            (2, 10, 'appointment_confirmed', 'Confirmé', 'Message')");
        $repository = new PdoUserNotificationRepository($connection);

        self::assertCount(1, $repository->findForUser(1, true));
        self::assertNull($repository->markAsRead(2, 1));
        self::assertNotNull($repository->markAsRead(1, 1)?->readAt);
        self::assertCount(0, $repository->findForUser(1, true));
    }
}
