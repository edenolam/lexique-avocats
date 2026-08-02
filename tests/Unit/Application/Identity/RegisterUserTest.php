<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Identity;

use App\Application\Identity\Exception\EmailAlreadyUsed;
use App\Application\Identity\Exception\WeakPassword;
use App\Application\Identity\Port\PasswordHasher;
use App\Application\Identity\Port\UserRepository;
use App\Application\Identity\Register\RegisterUser;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;
use PHPUnit\Framework\TestCase;

final class RegisterUserTest extends TestCase
{
    public function testItRegistersAClient(): void
    {
        $repository = new InMemoryUserRepository();
        $service = new RegisterUser($repository, new FakePasswordHasher());

        $user = $service->execute('client@example.com', 'MotDePasse123', Role::Client);

        self::assertSame(1, $user->id);
        self::assertSame(Role::Client, $user->role);
        self::assertSame('hashed:MotDePasse123', $user->passwordHash);
    }

    public function testItRejectsAWeakPassword(): void
    {
        $this->expectException(WeakPassword::class);

        (new RegisterUser(new InMemoryUserRepository(), new FakePasswordHasher()))
            ->execute('client@example.com', 'faible', Role::Client);
    }

    public function testItRejectsAnExistingEmail(): void
    {
        $repository = new InMemoryUserRepository();
        $service = new RegisterUser($repository, new FakePasswordHasher());
        $service->execute('client@example.com', 'MotDePasse123', Role::Client);

        $this->expectException(EmailAlreadyUsed::class);
        $service->execute('CLIENT@example.com', 'AutrePasse123', Role::Client);
    }
}

final class FakePasswordHasher implements PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        return 'hashed:' . $plainPassword;
    }

    public function verify(string $plainPassword, string $hash): bool
    {
        return $hash === 'hashed:' . $plainPassword;
    }
}

final class InMemoryUserRepository implements UserRepository
{
    /** @var array<int, User> */
    private array $users = [];

    public function existsByEmail(Email $email): bool
    {
        return $this->findByEmail($email) !== null;
    }

    public function findByEmail(Email $email): ?User
    {
        foreach ($this->users as $user) {
            if ($user->email->value === $email->value) {
                return $user;
            }
        }

        return null;
    }

    public function findById(int $id): ?User
    {
        return $this->users[$id] ?? null;
    }

    public function add(User $user): User
    {
        $user = $user->withId(count($this->users) + 1);
        $this->users[$user->id ?? 0] = $user;

        return $user;
    }
}
