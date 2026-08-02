<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Security;

use App\Infrastructure\Http\Security\SecurityHeaders;
use App\Presentation\Http\Response;
use PHPUnit\Framework\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function testItAddsSecurityHeadersWithoutLosingExistingHeaders(): void
    {
        $response = (new SecurityHeaders())->apply(Response::json(['status' => 'ok']));

        self::assertSame('application/json; charset=utf-8', $response->headers['Content-Type']);
        self::assertSame('nosniff', $response->headers['X-Content-Type-Options']);
        self::assertSame('DENY', $response->headers['X-Frame-Options']);
        self::assertSame('no-store', $response->headers['Cache-Control']);
    }
}
