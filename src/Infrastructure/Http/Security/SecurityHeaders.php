<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Security;

use App\Presentation\Http\Response;

final class SecurityHeaders
{
    public function apply(Response $response, string $requestId = ''): Response
    {
        return new Response($response->body, $response->status, [
            ...$response->headers,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self)',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; "
                . "connect-src 'self'; img-src 'self' data: https://tile.openstreetmap.org; frame-ancestors 'none'; base-uri 'none'",
            'Cache-Control' => 'no-store',
            ...($requestId === '' ? [] : ['X-Request-ID' => $requestId]),
        ]);
    }
}
