<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Identity;

use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Identity\Persistence\PdoUserRepository;
use PHPUnit\Framework\TestCase;

final class PdoUserRepositoryTest extends TestCase
{
    public function testItPersistsAndRetrievesAUser(): void
    {
        $connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $connection->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )');
        $repository = new PdoUserRepository($connection);

        $saved = $repository->add(User::register(
            new Email('avocat@example.com'),
            'password-hash',
            Role::Lawyer,
        ));
        $found = $repository->findByEmail(new Email('avocat@example.com'));

        self::assertNotNull($found);
        self::assertSame($saved->id, $found->id);
        self::assertSame(Role::Lawyer, $found->role);
        self::assertTrue($repository->existsByEmail(new Email('avocat@example.com')));
    }
}
