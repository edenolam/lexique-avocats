<?php

declare(strict_types=1);

namespace App\Application\Payment\Manage;

use App\Application\Appointment\Exception\AppointmentNotFound;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Payment\Exception\PaymentNotFound;
use App\Application\Payment\Port\{PaymentGateway,PaymentRepository};
use App\Domain\Identity\Role;
use App\Domain\Payment\{Payment,PaymentStatus};

final readonly class ManagePayments
{
    public function __construct(private GetCurrentUser $current, private AppointmentRepository $appointments, private PaymentRepository $payments, private PaymentGateway $gateway)
    {
    }
 /** @return array{payment:Payment,checkout_url:string} */
    public function create(int $appointmentId, string $key): array
    {
        $u = $this->current->execute();
        $a = $this->appointments->findById($appointmentId) ?? throw new AppointmentNotFound();
        if ($u?->id !== $a->clientUserId || $u->role !== Role::Client) {
            throw new AccessDenied('Seul le client du rendez-vous peut payer.');
        }if ($a->priceCents <= 0) {
            throw new \DomainException('Ce rendez-vous ne nécessite pas de paiement.');
        }$existing = $this->payments->findByAppointmentId($appointmentId);
        if ($existing !== null) {
            $g = $this->gateway->create($appointmentId, $existing->amountCents, $existing->idempotencyKey);
            return ['payment' => $existing,'checkout_url' => $g['checkout_url']];
        }$g = $this->gateway->create($appointmentId, $a->priceCents, $key);
        $p = $this->payments->save(new Payment(null, $appointmentId, 'local', $g['reference'], $a->priceCents, 'EUR', PaymentStatus::Pending, $key));
        return ['payment' => $p,'checkout_url' => $g['checkout_url']];
    }
    public function get(int $appointmentId): Payment
    {
        $u = $this->current->execute();
        $a = $this->appointments->findById($appointmentId) ?? throw new AppointmentNotFound();
        if ($u?->id !== $a->clientUserId) {
            throw new AccessDenied();
        }return $this->payments->findByAppointmentId($appointmentId) ?? throw new PaymentNotFound();
    }
    public function webhook(string $payload, string $signature): Payment
    {
        $d = $this->gateway->verifyWebhook($payload, $signature);
        return $this->payments->confirmWebhook($d['event_id'], 'local', $d['reference']) ?? throw new PaymentNotFound();
    }
    public function refundForAppointment(int $appointmentId): ?Payment
    {
        $p = $this->payments->findByAppointmentId($appointmentId);
        if ($p === null || $p->status !== PaymentStatus::Succeeded) {
            return $p;
        }$this->gateway->refund($p);
        return $this->payments->save($p->refund());
    }
}
