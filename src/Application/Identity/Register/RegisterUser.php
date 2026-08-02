<?php

declare(strict_types=1);

namespace App\Application\Identity\Register;

use App\Application\Identity\Exception\EmailAlreadyUsed;
use App\Application\Identity\Exception\WeakPassword;
use App\Application\Identity\Port\PasswordHasher;
use App\Application\Identity\Port\UserRepository;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;

final readonly class RegisterUser
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwordHasher,
    ) {
    }

    public function execute(string $email, string $password, Role $role): User
    {
        $email = new Email($email);
        if (!$this->isStrongPassword($password)) {
            throw new WeakPassword();
        }
        if ($this->users->existsByEmail($email)) {
            throw new EmailAlreadyUsed();
        }

        $user = User::register($email, $this->passwordHasher->hash($password), $role);

        return $this->users->add($user);
    }

    private function isStrongPassword(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1;
    }
}
