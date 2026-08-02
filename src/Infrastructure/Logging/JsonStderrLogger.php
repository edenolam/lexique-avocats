<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Application\Shared\Port\Logger;
use DateTimeImmutable;
use DateTimeZone;

final class JsonStderrLogger implements Logger
{
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $record = [
            'timestamp' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
        file_put_contents('php://stderr', json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }
}
