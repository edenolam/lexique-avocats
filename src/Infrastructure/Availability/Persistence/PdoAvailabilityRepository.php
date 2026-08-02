<?php

declare(strict_types=1);

namespace App\Infrastructure\Availability\Persistence;

use App\Application\Availability\Port\AvailabilityRepository;
use App\Domain\Availability\AvailabilitySchedule;
use App\Domain\Availability\TimeOff;
use App\Domain\Availability\WeeklyAvailability;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final readonly class PdoAvailabilityRepository implements AvailabilityRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function getForLawyer(int $lawyerId): AvailabilitySchedule
    {
        $statement = $this->connection->prepare('SELECT timezone FROM availability_settings WHERE lawyer_id = :lawyer_id');
        $statement->execute(['lawyer_id' => $lawyerId]);
        $timezone = $statement->fetchColumn() ?: 'Europe/Paris';
        $statement = $this->connection->prepare('SELECT weekday, start_time, end_time FROM weekly_availability WHERE lawyer_id = :lawyer_id ORDER BY weekday, start_time');
        $statement->execute(['lawyer_id' => $lawyerId]);
        $rules = array_map(static fn (array $row): WeeklyAvailability => WeeklyAvailability::create((int) $row['weekday'], (string) $row['start_time'], (string) $row['end_time']), $statement->fetchAll());
        $statement = $this->connection->prepare('SELECT id, start_at, end_at, reason FROM time_off_periods WHERE lawyer_id = :lawyer_id ORDER BY start_at');
        $statement->execute(['lawyer_id' => $lawyerId]);
        $utc = new DateTimeZone('UTC');
        $periods = array_map(static fn (array $row): TimeOff => new TimeOff(
            (int) $row['id'],
            $lawyerId,
            new DateTimeImmutable((string) $row['start_at'], $utc),
            new DateTimeImmutable((string) $row['end_at'], $utc),
            $row['reason'] === null ? null : (string) $row['reason'],
        ), $statement->fetchAll());

        return new AvailabilitySchedule($lawyerId, (string) $timezone, $rules, $periods);
    }

    public function replaceWeeklyRules(int $lawyerId, string $timezone, array $rules): AvailabilitySchedule
    {
        $this->connection->beginTransaction();
        try {
            $statement = $this->connection->prepare('INSERT INTO availability_settings (lawyer_id, timezone) VALUES (:lawyer_id, :timezone)
                ON CONFLICT(lawyer_id) DO UPDATE SET timezone = excluded.timezone, updated_at = CURRENT_TIMESTAMP');
            $statement->execute(['lawyer_id' => $lawyerId, 'timezone' => $timezone]);
            $statement = $this->connection->prepare('DELETE FROM weekly_availability WHERE lawyer_id = :lawyer_id');
            $statement->execute(['lawyer_id' => $lawyerId]);
            $statement = $this->connection->prepare('INSERT INTO weekly_availability (lawyer_id, weekday, start_time, end_time) VALUES (:lawyer_id, :weekday, :start_time, :end_time)');
            foreach ($rules as $rule) {
                $statement->execute(['lawyer_id' => $lawyerId, 'weekday' => $rule->weekday, 'start_time' => $rule->startTime, 'end_time' => $rule->endTime]);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $this->getForLawyer($lawyerId);
    }

    public function addTimeOff(TimeOff $timeOff): TimeOff
    {
        $statement = $this->connection->prepare('INSERT INTO time_off_periods (lawyer_id, start_at, end_at, reason) VALUES (:lawyer_id, :start_at, :end_at, :reason)');
        $statement->execute([
            'lawyer_id' => $timeOff->lawyerId,
            'start_at' => $timeOff->startAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'end_at' => $timeOff->endAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'reason' => $timeOff->reason,
        ]);

        return $timeOff->withId((int) $this->connection->lastInsertId());
    }

    public function removeTimeOff(int $id, int $lawyerId): bool
    {
        $statement = $this->connection->prepare('DELETE FROM time_off_periods WHERE id = :id AND lawyer_id = :lawyer_id');
        $statement->execute(['id' => $id, 'lawyer_id' => $lawyerId]);

        return $statement->rowCount() > 0;
    }
}
