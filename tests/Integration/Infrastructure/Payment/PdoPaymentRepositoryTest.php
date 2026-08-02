<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Payment;

use App\Domain\Payment\{Payment,PaymentStatus};
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Payment\Persistence\PdoPaymentRepository;
use PHPUnit\Framework\TestCase;

final class PdoPaymentRepositoryTest extends TestCase
{
    public function testWebhookIsIdempotent(): void
    {
        $db = ConnectionFactory::create(['dsn' => 'sqlite::memory:','user' => null,'password' => null]);
        $db->exec('CREATE TABLE payments(id INTEGER PRIMARY KEY AUTOINCREMENT,appointment_id INTEGER UNIQUE,provider TEXT,provider_reference TEXT UNIQUE,amount_cents INTEGER,currency TEXT,status TEXT,idempotency_key TEXT UNIQUE,created_at TEXT,updated_at TEXT);CREATE TABLE payment_webhook_events(event_id TEXT PRIMARY KEY,provider TEXT,received_at TEXT);');
        $repo = new PdoPaymentRepository($db);
        $p = $repo->save(new Payment(null, 1, 'local', 'ref-1', 15000, 'EUR', PaymentStatus::Pending, 'key-12345'));
        $repo->confirmWebhook('event-1', 'local', 'ref-1');
        $again = $repo->confirmWebhook('event-1', 'local', 'ref-1');
        self::assertSame(PaymentStatus::Succeeded, $again?->status);
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM payment_webhook_events')->fetchColumn());
        self::assertSame($p->id, $again?->id);
    }
}
