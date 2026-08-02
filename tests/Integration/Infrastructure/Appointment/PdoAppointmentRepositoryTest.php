<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Appointment;

use App\Application\Appointment\Exception\SlotUnavailable;
use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Infrastructure\Appointment\Persistence\PdoAppointmentRepository;
use App\Infrastructure\Database\ConnectionFactory;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoAppointmentRepositoryTest extends TestCase
{
    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $root = dirname(__DIR__, 4);
        foreach (glob($root . '/database/migrations/*.sql') ?: [] as $migration) {
            $this->connection->exec((string) file_get_contents($migration));
        }
        $this->connection->exec("INSERT INTO users (email, password_hash, role) VALUES ('avocat@example.com', 'hash', 'lawyer'), ('client@example.com', 'hash', 'client')");
        $this->connection->exec("INSERT INTO lawyers (user_id, first_name, last_name, bar_name, registration_number, address_line, postal_code, city) VALUES (1, 'Jeanne', 'Martin', 'Paris', 'BAR123', '1 rue de Paris', '75001', 'Paris')");
        $this->connection->exec("INSERT INTO consultation_services (lawyer_id, title, duration_minutes, price_cents, mode) VALUES (1, 'Consultation', 60, 15000, 'both')");
    }

    public function testItPreventsOverlappingAppointmentsAndReleasesCancelledSlots(): void
    {
        $repository = new PdoAppointmentRepository($this->connection);
        $first = $repository->book($this->appointment('2030-01-07T09:00:00+01:00', '2030-01-07T10:00:00+01:00'));

        try {
            $repository->book($this->appointment('2030-01-07T09:30:00+01:00', '2030-01-07T10:30:00+01:00'));
            self::fail('Un chevauchement aurait dû être refusé.');
        } catch (SlotUnavailable) {
            self::assertTrue(true);
        }

        $repository->save($first->cancel('Annulation', new DateTimeImmutable('2029-01-01')));
        $replacement = $repository->book($this->appointment('2030-01-07T09:30:00+01:00', '2030-01-07T10:30:00+01:00'));

        self::assertNotNull($replacement->id);
        self::assertCount(1, $repository->occupiedPeriods(1, new DateTimeImmutable('2030-01-07'), new DateTimeImmutable('2030-01-08')));
        self::assertCount(2, $repository->findForUser(2, null));
    }

    public function testNotificationsAreCommittedWithTheAppointment(): void
    {
        $repository = new PdoAppointmentRepository($this->connection);
        $saved = $repository->book($this->appointment('2030-01-07T09:00:00+01:00', '2030-01-07T10:00:00+01:00'));

        self::assertSame(2, (int) $this->connection->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn());
        self::assertSame(2, (int) $this->connection->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());

        try {
            $repository->book($this->appointment('2030-01-07T09:30:00+01:00', '2030-01-07T10:30:00+01:00'));
        } catch (SlotUnavailable) {
        }
        self::assertSame(2, (int) $this->connection->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn());

        $repository->save($saved->cancel('Annulation', new DateTimeImmutable('2029-01-01')));
        self::assertSame(4, (int) $this->connection->query('SELECT COUNT(*) FROM user_notifications')->fetchColumn());
        self::assertSame('cancelled', $this->connection->query("SELECT status FROM notification_outbox WHERE event_type = 'appointment_reminder'")->fetchColumn());
    }

    private function appointment(string $start, string $end): Appointment
    {
        return Appointment::book(2, 1, 1, AppointmentMode::Video, new DateTimeImmutable($start), new DateTimeImmutable($end), 15_000);
    }
}
