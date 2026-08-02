<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Identity\Security;

use App\Application\Identity\Exception\TooManyLoginAttempts;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Identity\Security\PdoLoginRateLimiter;
use PHPUnit\Framework\TestCase;

final class PdoLoginRateLimiterTest extends TestCase
{
    public function testItBlocksAfterFiveFailuresAndCanBeReset(): void
    {
        $connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $connection->exec('CREATE TABLE login_rate_limits (identifier VARCHAR(64) PRIMARY KEY, attempts INTEGER NOT NULL, window_started_at INTEGER NOT NULL)');
        $limiter = new PdoLoginRateLimiter($connection);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $limiter->assertAllowed('client@example.com', '127.0.0.1');
            $limiter->registerFailure('client@example.com', '127.0.0.1');
        }

        try {
            $limiter->assertAllowed('client@example.com', '127.0.0.1');
            self::fail('La sixième tentative aurait dû être bloquée.');
        } catch (TooManyLoginAttempts) {
            self::assertTrue(true);
        }

        $limiter->reset('client@example.com', '127.0.0.1');
        $limiter->assertAllowed('client@example.com', '127.0.0.1');
        self::assertTrue(true);
    }
}
