<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity\Persistence;

use App\Application\Identity\Port\UserRepository;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;
use DateTimeImmutable;
use PDO;

final readonly class PdoUserRepository implements UserRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function existsByEmail(Email $email): bool
    {
        $statement = $this->connection->prepare('SELECT 1 FROM users WHERE email = :email');
        $statement->execute(['email' => $email->value]);

        return $statement->fetchColumn() !== false;
    }

    public function findByEmail(Email $email): ?User
    {
        $statement = $this->connection->prepare('SELECT id, email, password_hash, role, created_at FROM users WHERE email = :email');
        $statement->execute(['email' => $email->value]);

        return $this->hydrate($statement->fetch());
    }

    public function findById(int $id): ?User
    {
        $statement = $this->connection->prepare('SELECT id, email, password_hash, role, created_at FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $this->hydrate($statement->fetch());
    }

    public function add(User $user): User
    {
        $statement = $this->connection->prepare(
            'INSERT INTO users (email, password_hash, role, created_at, updated_at) VALUES (:email, :password_hash, :role, :created_at, :updated_at)'
        );
        $createdAt = $user->createdAt->format('Y-m-d H:i:s');
        $statement->execute([
            'email' => $user->email->value,
            'password_hash' => $user->passwordHash,
            'role' => $user->role->value,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $user->withId((int) $this->connection->lastInsertId());
    }

    /** @param array<string, mixed>|false $row */
    private function hydrate(array|false $row): ?User
    {
        if ($row === false) {
            return null;
        }

        return User::reconstitute(
            (int) $row['id'],
            new Email((string) $row['email']),
            (string) $row['password_hash'],
            Role::from((string) $row['role']),
            new DateTimeImmutable((string) $row['created_at']),
        );
    }
}
