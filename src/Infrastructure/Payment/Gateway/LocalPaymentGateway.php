<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Gateway;

use App\Application\Payment\Exception\InvalidWebhook;
use App\Application\Payment\Port\PaymentGateway;
use App\Domain\Payment\Payment;

final readonly class LocalPaymentGateway implements PaymentGateway
{
    public function __construct(private string $secret)
    {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('Le secret webhook doit contenir au moins 32 caractères.');
        }
    }
    public function create(int $appointmentId, int $amountCents, string $idempotencyKey): array
    {
        $ref = 'local_' . hash('sha256', $appointmentId . '|' . $idempotencyKey);
        return ['reference' => $ref,'checkout_url' => '/payments/local/' . $ref];
    }

    /** @return array{event_id: string, reference: string} */
    public function verifyWebhook(string $payload, string $signature): array
    {
        if (!hash_equals(hash_hmac('sha256', $payload, $this->secret), $signature)) {
            throw new InvalidWebhook();
        }try {
            $data = json_decode($payload, true, flags:JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidWebhook();
        }if (!is_array($data) || !is_string($data['event_id'] ?? null) || !is_string($data['reference'] ?? null)) {
            throw new InvalidWebhook();
        }return $data;
    }
    public function refund(Payment $payment): void
    {
    }
}
