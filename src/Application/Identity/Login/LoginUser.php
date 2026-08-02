<?php

declare(strict_types=1);

namespace App\Application\Identity\Login;

use App\Application\Identity\Exception\InvalidCredentials;
use App\Application\Identity\Port\AuthenticatedSession;
use App\Application\Identity\Port\PasswordHasher;
use App\Application\Identity\Port\UserRepository;
use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;

final readonly class LoginUser
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwordHasher,
        private AuthenticatedSession $session,
    ) {
    }

    public function execute(string $email, string $password): User
    {
        $user = $this->users->findByEmail(new Email($email));
        if ($user === null || !$this->passwordHasher->verify($password, $user->passwordHash)) {
            throw new InvalidCredentials();
        }

        $this->session->authenticate($user->id ?? throw new \LogicException('Utilisateur non persisté.'));

        return $user;
    }
}
