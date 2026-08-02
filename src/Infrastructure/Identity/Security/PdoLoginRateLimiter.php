<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity\Security;

use App\Application\Identity\Exception\TooManyLoginAttempts;
use App\Application\Identity\Security\LoginRateLimiter;
use PDO;

final readonly class PdoLoginRateLimiter implements LoginRateLimiter
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 900;

    public function __construct(private PDO $connection)
    {
    }

    public function assertAllowed(string $email, string $clientIp): void
    {
        $record = $this->record($this->identifier($email, $clientIp));
        if ($record !== null && time() - $record['window_started_at'] < self::WINDOW_SECONDS && $record['attempts'] >= self::MAX_ATTEMPTS) {
            throw new TooManyLoginAttempts();
        }
    }

    public function registerFailure(string $email, string $clientIp): void
    {
        $identifier = $this->identifier($email, $clientIp);
        $record = $this->record($identifier);
        $now = time();
        if ($record === null) {
            $statement = $this->connection->prepare('INSERT INTO login_rate_limits (identifier, attempts, window_started_at) VALUES (:identifier, 1, :started_at)');
            $statement->execute(['identifier' => $identifier, 'started_at' => $now]);
            return;
        }
        $expired = $now - $record['window_started_at'] >= self::WINDOW_SECONDS;
        $statement = $this->connection->prepare('UPDATE login_rate_limits SET attempts = :attempts, window_started_at = :started_at WHERE identifier = :identifier');
        $statement->execute([
            'attempts' => $expired ? 1 : $record['attempts'] + 1,
            'started_at' => $expired ? $now : $record['window_started_at'],
            'identifier' => $identifier,
        ]);
    }

    public function reset(string $email, string $clientIp): void
    {
        $statement = $this->connection->prepare('DELETE FROM login_rate_limits WHERE identifier = :identifier');
        $statement->execute(['identifier' => $this->identifier($email, $clientIp)]);
    }

    /** @return array{attempts: int, window_started_at: int}|null */
    private function record(string $identifier): ?array
    {
        $statement = $this->connection->prepare('SELECT attempts, window_started_at FROM login_rate_limits WHERE identifier = :identifier');
        $statement->execute(['identifier' => $identifier]);
        $row = $statement->fetch();

        return $row === false ? null : ['attempts' => (int) $row['attempts'], 'window_started_at' => (int) $row['window_started_at']];
    }

    private function identifier(string $email, string $clientIp): string
    {
        return hash('sha256', strtolower(trim($email)) . '|' . $clientIp);
    }
}
