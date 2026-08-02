<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Persistence;

use App\Application\Payment\Port\PaymentRepository;
use App\Domain\Payment\{Payment,PaymentStatus};
use PDO;
use Throwable;

final readonly class PdoPaymentRepository implements PaymentRepository
{
    public function __construct(private PDO $db)
    {
    }
    public function findByAppointmentId(int $id): ?Payment
    {
        return $this->one('appointment_id', $id);
    }
    public function findByProviderReference(string $ref): ?Payment
    {
        return $this->one('provider_reference', $ref);
    }
    public function save(Payment $p): Payment
    {
        if ($p->id === null) {
            $s = $this->db->prepare('INSERT INTO payments(appointment_id,provider,provider_reference,amount_cents,currency,status,idempotency_key) VALUES(:a,:p,:r,:m,:c,:s,:i)');
            $s->execute(['a' => $p->appointmentId,'p' => $p->provider,'r' => $p->providerReference,'m' => $p->amountCents,'c' => $p->currency,'s' => $p->status->value,'i' => $p->idempotencyKey]);
            return $p->withId((int)$this->db->lastInsertId());
        }
        $s = $this->db->prepare('UPDATE payments SET status=:s,updated_at=CURRENT_TIMESTAMP WHERE id=:id');
        $s->execute(['s' => $p->status->value,'id' => $p->id]);
        return $p;
    }
    public function confirmWebhook(string $eventId, string $provider, string $reference): ?Payment
    {
        $this->db->beginTransaction();
        try {
            $s = $this->db->prepare('INSERT OR IGNORE INTO payment_webhook_events(event_id,provider) VALUES(:e,:p)');
            $s->execute(['e' => $eventId,'p' => $provider]);
            $payment = $this->findByProviderReference($reference);
            if ($s->rowCount() > 0 && $payment?->status === PaymentStatus::Pending) {
                $payment = $this->save($payment->succeed());
            }$this->db->commit();
            return $payment;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    private function one(string $column, int|string $value): ?Payment
    {
        $s = $this->db->prepare("SELECT * FROM payments WHERE $column=:v");
        $s->execute(['v' => $value]);
        $r = $s->fetch();
        return $r === false ? null : new Payment((int)$r['id'], (int)$r['appointment_id'], (string)$r['provider'], (string)$r['provider_reference'], (int)$r['amount_cents'], (string)$r['currency'], PaymentStatus::from((string)$r['status']), (string)$r['idempotency_key']);
    }
}
