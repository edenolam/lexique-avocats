<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Notification;

use App\Infrastructure\Notification\Persistence\PdoNotificationOutboxRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class PdoNotificationOutboxRepositoryTest extends TestCase
{
    private PDO $db;
    private PdoNotificationOutboxRepository $outbox;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec((string) file_get_contents(dirname(__DIR__, 4) . '/database/migrations/008_notifications.sql'));
        $this->db->exec("INSERT INTO notification_outbox (event_key, event_type, payload)
            VALUES ('event-1', 'appointment_confirmed', '{}')");
        $this->outbox = new PdoNotificationOutboxRepository($this->db);
    }

    public function testClaimCommitsAndDoesNotReturnTheSameNotificationTwice(): void
    {
        $rows = $this->outbox->claimPending(1);
        self::assertSame([1], array_column($rows, 'id'));
        self::assertSame('processing', $this->db->query('SELECT status FROM notification_outbox')->fetchColumn());
        self::assertSame([], $this->outbox->claimPending(1));
    }

    public function testFailedClaimReleasesTransactionForRetry(): void
    {
        $this->db->exec("CREATE TRIGGER fail_claim BEFORE UPDATE ON notification_outbox
            BEGIN SELECT RAISE(ABORT, 'claim failed'); END");
        try {
            $this->outbox->claimPending(1);
            self::fail('La mise à jour aurait dû échouer.');
        } catch (PDOException $error) {
            self::assertStringContainsString('claim failed', $error->getMessage());
        }
        $this->db->exec('DROP TRIGGER fail_claim');
        self::assertSame([1], array_column($this->outbox->claimPending(1), 'id'));
    }
}
