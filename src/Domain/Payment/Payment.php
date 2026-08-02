<?php

declare(strict_types=1);

namespace App\Domain\Payment;

final readonly class Payment
{
    public function __construct(public ?int $id, public int $appointmentId, public string $provider, public string $providerReference, public int $amountCents, public string $currency, public PaymentStatus $status, public string $idempotencyKey)
    {
        if ($amountCents <= 0 || $currency !== 'EUR' || trim($idempotencyKey) === '') {
            throw new \InvalidArgumentException('Les informations de paiement sont invalides.');
        }
    }
    public function withId(int $id): self
    {
        return new self($id, $this->appointmentId, $this->provider, $this->providerReference, $this->amountCents, $this->currency, $this->status, $this->idempotencyKey);
    }
    public function succeed(): self
    {
        if ($this->status !== PaymentStatus::Pending) {
            throw new \DomainException('Ce paiement ne peut pas être confirmé.');
        }return $this->copy(PaymentStatus::Succeeded);
    }
    public function refund(): self
    {
        if ($this->status !== PaymentStatus::Succeeded) {
            throw new \DomainException('Seul un paiement réussi peut être remboursé.');
        }return $this->copy(PaymentStatus::Refunded);
    }
    private function copy(PaymentStatus $status): self
    {
        return new self($this->id, $this->appointmentId, $this->provider, $this->providerReference, $this->amountCents, $this->currency, $status, $this->idempotencyKey);
    }
}
