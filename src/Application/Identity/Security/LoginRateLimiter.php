<?php

declare(strict_types=1);

namespace App\Application\Identity\Security;

interface LoginRateLimiter
{
    public function assertAllowed(string $email, string $clientIp): void;
    public function registerFailure(string $email, string $clientIp): void;
    public function reset(string $email, string $clientIp): void;
}
