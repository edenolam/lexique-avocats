<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Payment;

use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use PHPUnit\Framework\TestCase;

final class PaymentTest extends TestCase
{
    public function testPaymentLifecycle(): void
    {
        $p = new Payment(null, 1, 'local', 'ref', 15000, 'EUR', PaymentStatus::Pending, 'key');
        self::assertSame(PaymentStatus::Succeeded, $p->succeed()->status);
        self::assertSame(PaymentStatus::Refunded, $p->succeed()->refund()->status);
    }
}
