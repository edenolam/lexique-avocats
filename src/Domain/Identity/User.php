<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Identity\ValueObject\Email;
use DateTimeImmutable;
use LogicException;

final readonly class User
{
    private function __construct(
        public ?int $id,
        public Email $email,
        public string $passwordHash,
        public Role $role,
        public DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(Email $email, string $passwordHash, Role $role): self
    {
        if (!$role->canSelfRegister()) {
            throw new LogicException('Un administrateur ne peut pas être créé par inscription publique.');
        }

        return new self(null, $email, $passwordHash, $role, new DateTimeImmutable());
    }

    public static function createAdmin(Email $email, string $passwordHash): self
    {
        return new self(null, $email, $passwordHash, Role::Admin, new DateTimeImmutable());
    }

    public static function reconstitute(
        int $id,
        Email $email,
        string $passwordHash,
        Role $role,
        DateTimeImmutable $createdAt,
    ): self {
        return new self($id, $email, $passwordHash, $role, $createdAt);
    }

    public function withId(int $id): self
    {
        if ($this->id !== null) {
            throw new LogicException('Cet utilisateur possède déjà un identifiant.');
        }

        return new self($id, $this->email, $this->passwordHash, $this->role, $this->createdAt);
    }
}
