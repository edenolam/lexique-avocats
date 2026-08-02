<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Availability;

use App\Domain\Availability\TimeOff;
use App\Domain\Availability\WeeklyAvailability;
use App\Infrastructure\Availability\Persistence\PdoAvailabilityRepository;
use App\Infrastructure\Database\ConnectionFactory;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoAvailabilityRepositoryTest extends TestCase
{
    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $root = dirname(__DIR__, 4);
        foreach (glob($root . '/database/migrations/*.sql') ?: [] as $migration) {
            $this->connection->exec((string) file_get_contents($migration));
        }
        $this->connection->exec("INSERT INTO users (email, password_hash, role) VALUES ('avocat@example.com', 'hash', 'lawyer')");
        $this->connection->exec("INSERT INTO lawyers (user_id, first_name, last_name, bar_name, registration_number, address_line, postal_code, city) VALUES (1, 'Jeanne', 'Martin', 'Paris', 'BAR123', '1 rue de Paris', '75001', 'Paris')");
    }

    public function testItReplacesRulesAndManagesTimeOff(): void
    {
        $repository = new PdoAvailabilityRepository($this->connection);
        $schedule = $repository->replaceWeeklyRules(1, 'Europe/Paris', [
            WeeklyAvailability::create(1, '09:00', '12:00'),
            WeeklyAvailability::create(3, '14:00', '18:00'),
        ]);
        $timeOff = $repository->addTimeOff(new TimeOff(null, 1, new DateTimeImmutable('2030-01-07T09:00:00+01:00'), new DateTimeImmutable('2030-01-07T10:00:00+01:00'), 'Audience'));

        $found = $repository->getForLawyer(1);
        self::assertSame('Europe/Paris', $schedule->timezone);
        self::assertCount(2, $found->weeklyRules);
        self::assertCount(1, $found->timeOffPeriods);
        self::assertSame('Audience', $found->timeOffPeriods[0]->reason);
        self::assertTrue($repository->removeTimeOff($timeOff->id ?? 0, 1));
        self::assertCount(0, $repository->getForLawyer(1)->timeOffPeriods);
    }
}
