<?php

declare(strict_types=1);

namespace App\Application\Payment\Port;

use App\Domain\Payment\Payment;

interface PaymentRepository
{
    public function findByAppointmentId(int $appointmentId): ?Payment;
    public function findByProviderReference(string $reference): ?Payment;
    public function save(Payment $payment): Payment;
    public function confirmWebhook(string $eventId, string $provider, string $reference): ?Payment;
}
