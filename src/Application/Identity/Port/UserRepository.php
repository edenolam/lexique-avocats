<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;

interface UserRepository
{
    public function existsByEmail(Email $email): bool;

    public function findByEmail(Email $email): ?User;

    public function findById(int $id): ?User;

    public function add(User $user): User;
}
