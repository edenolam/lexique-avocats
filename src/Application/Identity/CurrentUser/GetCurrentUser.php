<?php

declare(strict_types=1);

namespace App\Application\Identity\CurrentUser;

use App\Application\Identity\Port\AuthenticatedSession;
use App\Application\Identity\Port\UserRepository;
use App\Domain\Identity\User;

final readonly class GetCurrentUser
{
    public function __construct(
        private UserRepository $users,
        private AuthenticatedSession $session,
    ) {
    }

    public function execute(): ?User
    {
        $id = $this->session->userId();

        return $id === null ? null : $this->users->findById($id);
    }
}
