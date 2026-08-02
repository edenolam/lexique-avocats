<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Payment\Manage\ManagePayments;
use App\Domain\Payment\Payment;
use App\Presentation\Http\{Request,Response};

final readonly class PaymentController
{
    public function __construct(private ManagePayments $payments)
    {
    }
    public function create(Request $r): Response
    {
        $key = $r->headers['idempotency-key'] ?? null;
        if (!is_string($key) || strlen($key) < 8) {
            throw new \InvalidArgumentException('Une clé Idempotency-Key est obligatoire.');
        }$result = $this->payments->create($this->id($r), $key);
        return Response::json(['payment' => $this->serialize($result['payment']),'checkout_url' => $result['checkout_url']], 201);
    }
    public function show(Request $r): Response
    {
        return Response::json(['payment' => $this->serialize($this->payments->get($this->id($r)))]);
    }
    public function webhook(Request $r): Response
    {
        $sig = $r->headers['x-payment-signature'] ?? '';
        $p = $this->payments->webhook($r->rawBody, $sig);
        return Response::json(['payment' => $this->serialize($p)]);
    }
    private function id(Request $r): int
    {
        $v = $r->routeParameters['id'] ?? '';
        if (!ctype_digit($v) || (int)$v <= 0) {
            throw new \InvalidArgumentException('Identifiant invalide.');
        }return(int)$v;
    }
    /** @return array{id: ?int, appointment_id: int, amount_cents: int, currency: string, status: string, provider: string} */
    private function serialize(Payment $p): array
    {
        return['id' => $p->id,'appointment_id' => $p->appointmentId,'amount_cents' => $p->amountCents,'currency' => $p->currency,'status' => $p->status->value,'provider' => $p->provider];
    }
}
