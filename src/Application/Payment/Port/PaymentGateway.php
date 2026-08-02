<?php

declare(strict_types=1);

namespace App\Application\Payment\Port;

use App\Domain\Payment\Payment;

interface PaymentGateway
{
    /** @return array{reference: string, checkout_url: string} */
    public function create(int $appointmentId, int $amountCents, string $idempotencyKey): array;

    /** @return array{event_id: string, reference: string} */
    public function verifyWebhook(string $payload, string $signature): array;

    public function refund(Payment $payment): void;
}
