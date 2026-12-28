<?php

declare(strict_types=1);

namespace App\Infrastructure\Appointment\Persistence;

use App\Application\Appointment\Exception\SlotUnavailable;
use App\Application\Appointment\Port\AppointmentRepository;
use App\Domain\Appointment\Appointment;
use App\Domain\Appointment\AppointmentMode;
use App\Domain\Appointment\AppointmentStatus;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use Throwable;

final readonly class PdoAppointmentRepository implements AppointmentRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function findById(int $id): ?Appointment
    {
        $statement = $this->connection->prepare('SELECT * FROM appointments WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findForUser(int $userId, ?int $lawyerId): array
    {
        $sql = $lawyerId === null
            ? 'SELECT * FROM appointments WHERE client_user_id = :value ORDER BY start_at'
            : 'SELECT * FROM appointments WHERE lawyer_id = :value ORDER BY start_at';
        $statement = $this->connection->prepare($sql);
        $statement->execute(['value' => $lawyerId ?? $userId]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    public function occupiedPeriods(int $lawyerId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $statement = $this->connection->prepare("SELECT start_at, end_at FROM appointments
            WHERE lawyer_id = :lawyer_id AND status = 'confirmed' AND start_at < :to AND end_at > :from");
        $statement->execute([
            'lawyer_id' => $lawyerId,
            'from' => self::utc($from),
            'to' => self::utc($to),
        ]);
        $utc = new DateTimeZone('UTC');

        return array_map(static fn (array $row): array => [
            'start_at' => new DateTimeImmutable((string) $row['start_at'], $utc),
            'end_at' => new DateTimeImmutable((string) $row['end_at'], $utc),
        ], $statement->fetchAll());
    }

    public function book(Appointment $appointment): Appointment
    {
        $this->beginWriteTransaction();
        try {
            if ($this->hasOverlap($appointment)) {
                throw new SlotUnavailable();
            }
            $saved = $this->insert($appointment);
            $this->emitAppointmentEvent($saved, 'appointment_confirmed');
            $this->scheduleReminder($saved);
            $this->commitWriteTransaction();

            return $saved;
        } catch (Throwable $exception) {
            $this->rollbackWriteTransaction();
            if ($exception instanceof PDOException) {
                throw new SlotUnavailable();
            }
            throw $exception;
        }
    }

    public function save(Appointment $appointment): Appointment
    {
        $this->beginWriteTransaction();
        try {
            $this->updateStatus($appointment);
            if ($appointment->status === AppointmentStatus::Cancelled) {
                $this->cancelReminder($appointment->id ?? 0);
                $this->emitAppointmentEvent($appointment, 'appointment_cancelled');
            }
            $this->commitWriteTransaction();

            return $appointment;
        } catch (Throwable $exception) {
            $this->rollbackWriteTransaction();
            throw $exception;
        }
    }

    private function updateStatus(Appointment $appointment): void
    {
        $statement = $this->connection->prepare('UPDATE appointments SET status = :status,
            cancellation_reason = :cancellation_reason, cancelled_at = :cancelled_at,
            updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $statement->execute([
            'status' => $appointment->status->value,
            'cancellation_reason' => $appointment->cancellationReason,
            'cancelled_at' => $appointment->cancelledAt === null ? null : self::utc($appointment->cancelledAt),
            'id' => $appointment->id,
        ]);
    }

    public function reschedule(Appointment $cancelledAppointment, Appointment $replacement): Appointment
    {
        $this->beginWriteTransaction();
        try {
            $this->updateStatus($cancelledAppointment);
            $this->cancelReminder($cancelledAppointment->id ?? 0);
            if ($this->hasOverlap($replacement)) {
                throw new SlotUnavailable();
            }
            $saved = $this->insert($replacement);
            $this->emitAppointmentEvent($saved, 'appointment_rescheduled', $cancelledAppointment->id);
            $this->scheduleReminder($saved);
            $this->commitWriteTransaction();

            return $saved;
        } catch (Throwable $exception) {
            $this->rollbackWriteTransaction();
            if ($exception instanceof PDOException) {
                throw new SlotUnavailable();
            }
            throw $exception;
        }
    }

    private function insert(Appointment $appointment): Appointment
    {
        $statement = $this->connection->prepare('INSERT INTO appointments
            (client_user_id, lawyer_id, consultation_service_id, mode, start_at, end_at, price_cents, status)
            VALUES (:client_user_id, :lawyer_id, :service_id, :mode, :start_at, :end_at, :price_cents, :status)');
        $statement->execute([
            'client_user_id' => $appointment->clientUserId,
            'lawyer_id' => $appointment->lawyerId,
            'service_id' => $appointment->serviceId,
            'mode' => $appointment->mode->value,
            'start_at' => self::utc($appointment->startAt),
            'end_at' => self::utc($appointment->endAt),
            'price_cents' => $appointment->priceCents,
            'status' => $appointment->status->value,
        ]);

        return $appointment->withId((int) $this->connection->lastInsertId());
    }

    private function hasOverlap(Appointment $appointment): bool
    {
        $statement = $this->connection->prepare("SELECT 1 FROM appointments WHERE lawyer_id = :lawyer_id
            AND status = 'confirmed' AND start_at < :end_at AND end_at > :start_at LIMIT 1");
        $statement->execute([
            'lawyer_id' => $appointment->lawyerId,
            'start_at' => self::utc($appointment->startAt),
            'end_at' => self::utc($appointment->endAt),
        ]);

        return $statement->fetchColumn() !== false;
    }

    private function beginWriteTransaction(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('BEGIN IMMEDIATE');
            return;
        }
        $this->connection->beginTransaction();
    }

    // PHP 8.3 PDO does not track SQLite transactions opened with BEGIN IMMEDIATE.
    private function commitWriteTransaction(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('COMMIT');
            return;
        }
        $this->connection->commit();
    }

    private function rollbackWriteTransaction(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('ROLLBACK');
            return;
        }
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }

    private function emitAppointmentEvent(Appointment $appointment, string $eventType, ?int $previousAppointmentId = null): void
    {
        $appointmentId = $appointment->id ?? throw new \LogicException('Rendez-vous non persisté.');
        $lawyerUserId = $this->lawyerUserId($appointment->lawyerId);
        [$title, $message] = match ($eventType) {
            'appointment_confirmed' => ['Rendez-vous confirmé', 'Un nouveau rendez-vous a été confirmé.'],
            'appointment_cancelled' => ['Rendez-vous annulé', 'Le rendez-vous a été annulé.'],
            'appointment_rescheduled' => ['Rendez-vous reporté', 'Le rendez-vous a été reporté à un nouveau créneau.'],
            default => throw new \LogicException('Type de notification inconnu.'),
        };
        $notification = $this->connection->prepare('INSERT INTO user_notifications
            (recipient_user_id, appointment_id, type, title, message) VALUES (:recipient_user_id, :appointment_id, :type, :title, :message)');
        foreach (array_unique([$appointment->clientUserId, $lawyerUserId]) as $recipientUserId) {
            $notification->execute([
                'recipient_user_id' => $recipientUserId,
                'appointment_id' => $appointmentId,
                'type' => $eventType,
                'title' => $title,
                'message' => $message,
            ]);
        }
        $payload = [
            'appointment_id' => $appointmentId,
            'previous_appointment_id' => $previousAppointmentId,
            'recipient_user_ids' => [$appointment->clientUserId, $lawyerUserId],
            'start_at' => $appointment->startAt->format(DATE_ATOM),
            'mode' => $appointment->mode->value,
        ];
        $outbox = $this->connection->prepare('INSERT INTO notification_outbox (event_key, event_type, payload) VALUES (:event_key, :event_type, :payload)');
        $outbox->execute([
            'event_key' => sprintf('appointment:%d:%s', $appointmentId, $eventType),
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    private function scheduleReminder(Appointment $appointment): void
    {
        $appointmentId = $appointment->id ?? throw new \LogicException('Rendez-vous non persisté.');
        $availableAt = $appointment->startAt->modify('-24 hours');
        $statement = $this->connection->prepare('INSERT INTO notification_outbox
            (event_key, event_type, payload, available_at) VALUES (:event_key, :event_type, :payload, :available_at)');
        $statement->execute([
            'event_key' => sprintf('appointment:%d:reminder', $appointmentId),
            'event_type' => 'appointment_reminder',
            'payload' => json_encode([
                'appointment_id' => $appointmentId,
                'recipient_user_ids' => [$appointment->clientUserId, $this->lawyerUserId($appointment->lawyerId)],
                'start_at' => $appointment->startAt->format(DATE_ATOM),
            ], JSON_THROW_ON_ERROR),
            'available_at' => self::utc($availableAt),
        ]);
    }

    private function cancelReminder(int $appointmentId): void
    {
        $statement = $this->connection->prepare("UPDATE notification_outbox SET status = 'cancelled'
            WHERE event_key = :event_key AND status = 'pending'");
        $statement->execute(['event_key' => sprintf('appointment:%d:reminder', $appointmentId)]);
    }

    private function lawyerUserId(int $lawyerId): int
    {
        $statement = $this->connection->prepare('SELECT user_id FROM lawyers WHERE id = :id');
        $statement->execute(['id' => $lawyerId]);

        return (int) $statement->fetchColumn();
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Appointment
    {
        $utc = new DateTimeZone('UTC');

        return Appointment::reconstitute(
            (int) $row['id'],
            (int) $row['client_user_id'],
            (int) $row['lawyer_id'],
            (int) $row['consultation_service_id'],
            AppointmentMode::from((string) $row['mode']),
            new DateTimeImmutable((string) $row['start_at'], $utc),
            new DateTimeImmutable((string) $row['end_at'], $utc),
            (int) $row['price_cents'],
            AppointmentStatus::from((string) $row['status']),
            $row['cancellation_reason'] === null ? null : (string) $row['cancellation_reason'],
            $row['cancelled_at'] === null ? null : new DateTimeImmutable((string) $row['cancelled_at'], $utc),
        );
    }

    private static function utc(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
