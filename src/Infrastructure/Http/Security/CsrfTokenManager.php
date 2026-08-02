<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Security;

use App\Infrastructure\Identity\Security\PhpSession;

final readonly class CsrfTokenManager
{
    private const SESSION_KEY = 'csrf_token';

    public function __construct(private PhpSession $session)
    {
    }

    public function token(): string
    {
        $this->session->start();
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    public function validate(?string $token): bool
    {
        $expected = $this->token();

        return is_string($token) && hash_equals($expected, $token);
    }
}
