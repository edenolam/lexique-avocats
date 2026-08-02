<?php

declare(strict_types=1);

namespace App\Application\Identity\Port;

interface AuthenticatedSession
{
    public function authenticate(int $userId): void;

    public function userId(): ?int;

    public function clear(): void;
}
