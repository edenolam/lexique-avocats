<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification\Persistence;

use App\Application\Notification\Port\NotificationOutboxRepository;
use PDO;
use RuntimeException;
use Throwable;

final readonly class PdoNotificationOutboxRepository implements NotificationOutboxRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function claimPending(int $limit): array
    {
        $limit = max(1, min($limit, 100));
        // PHP 8.3 PDO does not track SQLite transactions opened with BEGIN IMMEDIATE.
        $sqlite = $this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($sqlite) {
            $this->connection->exec('BEGIN IMMEDIATE');
        } else {
            $this->connection->beginTransaction();
        }
        try {
            $rows = $this->connection->query("SELECT id, event_type, payload FROM notification_outbox
                WHERE status = 'pending' AND available_at <= CURRENT_TIMESTAMP
                ORDER BY available_at, id LIMIT " . $limit)->fetchAll();
            if ($rows !== []) {
                $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
                $statement = $this->connection->prepare('UPDATE notification_outbox SET status = \'processing\' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
                $statement->execute($ids);
            }
            if ($sqlite) {
                $this->connection->exec('COMMIT');
            } else {
                $this->connection->commit();
            }
        } catch (Throwable $exception) {
            if ($sqlite) {
                $this->connection->exec('ROLLBACK');
            } elseif ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }

        return array_map(static function (array $row): array {
            $payload = json_decode((string) $row['payload'], true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new RuntimeException('Payload de notification invalide.');
            }
            return ['id' => (int) $row['id'], 'event_type' => (string) $row['event_type'], 'payload' => $payload];
        }, $rows);
    }

    public function markProcessed(int $id): void
    {
        $statement = $this->connection->prepare("UPDATE notification_outbox SET status = 'processed', processed_at = CURRENT_TIMESTAMP, attempts = attempts + 1 WHERE id = :id AND status = 'processing'");
        $statement->execute(['id' => $id]);
    }

    public function markFailed(int $id, string $error): void
    {
        $statement = $this->connection->prepare("UPDATE notification_outbox SET
            attempts = attempts + 1,
            status = CASE WHEN attempts + 1 >= 5 THEN 'failed' ELSE 'pending' END,
            available_at = datetime(CURRENT_TIMESTAMP, '+5 minutes'),
            last_error = :error
            WHERE id = :id AND status = 'processing'");
        $statement->execute(['id' => $id, 'error' => mb_substr($error, 0, 2000)]);
    }
}
