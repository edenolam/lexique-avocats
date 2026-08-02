<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity\Security;

use App\Application\Identity\Port\AuthenticatedSession;

final class PhpSession implements AuthenticatedSession
{
    private const USER_ID = 'authenticated_user_id';

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('LEXIQUE_AVOCATS_SESSION');
        session_set_cookie_params([
            'httponly' => true,
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
            'path' => '/',
        ]);
        session_start();
    }

    public function authenticate(int $userId): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION[self::USER_ID] = $userId;
    }

    public function userId(): ?int
    {
        $this->start();
        $id = $_SESSION[self::USER_ID] ?? null;

        return is_int($id) ? $id : null;
    }

    public function clear(): void
    {
        $this->start();
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
