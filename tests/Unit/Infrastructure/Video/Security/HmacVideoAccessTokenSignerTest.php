<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Video\Security;

use App\Application\Video\Exception\VideoAccessDenied;
use App\Infrastructure\Video\Security\HmacVideoAccessTokenSigner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class HmacVideoAccessTokenSignerTest extends TestCase
{
    public function testItIssuesAndVerifiesAToken(): void
    {
        $signer = new HmacVideoAccessTokenSigner(str_repeat('s', 32));

        $token = $signer->issue(10, 20, 'room-opaque', new DateTimeImmutable('+1 hour'));
        $claims = $signer->verify($token);

        self::assertSame(10, $claims['appointment_id']);
        self::assertSame(20, $claims['user_id']);
        self::assertSame('room-opaque', $claims['room_id']);
    }

    public function testItRejectsATamperedToken(): void
    {
        $signer = new HmacVideoAccessTokenSigner(str_repeat('s', 32));
        $token = $signer->issue(10, 20, 'room-opaque', new DateTimeImmutable('+1 hour'));
        $this->expectException(VideoAccessDenied::class);

        $signer->verify('x' . $token);
    }
}
