<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Security;

use App\Presentation\Http\Request;

final readonly class CsrfProtection
{
    /** @var list<string> */
    private const EXEMPT_PATHS = [
        '/auth/login',
        '/auth/register/client',
        '/auth/register/lawyer',
        '/webhooks/payments/local',
    ];

    public function __construct(private CsrfTokenManager $tokens)
    {
    }

    public function validate(Request $request): void
    {
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $path = $request->path === '/' ? '/' : '/' . trim($request->path, '/');
        if (in_array($path, self::EXEMPT_PATHS, true)) {
            return;
        }
        if (!$this->tokens->validate($request->headers['x-csrf-token'] ?? null)) {
            throw new InvalidCsrfToken();
        }
    }
}
