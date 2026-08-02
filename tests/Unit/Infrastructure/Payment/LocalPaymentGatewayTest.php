<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Payment;

use App\Application\Payment\Exception\InvalidWebhook;
use App\Infrastructure\Payment\Gateway\LocalPaymentGateway;
use PHPUnit\Framework\TestCase;

final class LocalPaymentGatewayTest extends TestCase
{
    public function testItVerifiesSignedWebhook(): void
    {
        $secret = str_repeat('x', 32);
        $g = new LocalPaymentGateway($secret);
        $body = '{"event_id":"evt-1","reference":"ref-1"}';
        self::assertSame('evt-1', $g->verifyWebhook($body, hash_hmac('sha256', $body, $secret))['event_id']);
    }
    public function testItRejectsBadSignature(): void
    {
        $this->expectException(InvalidWebhook::class);
        (new LocalPaymentGateway(str_repeat('x', 32)))->verifyWebhook('{}', 'bad');
    }
}
