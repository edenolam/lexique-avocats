<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Service;

use App\Domain\Service\ConsultationMode;
use App\Domain\Service\ConsultationService;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Service\Persistence\PdoConsultationServiceRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoConsultationServiceRepositoryTest extends TestCase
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

    public function testItPersistsUpdatesAndFiltersActiveServices(): void
    {
        $repository = new PdoConsultationServiceRepository($this->connection);
        $saved = $repository->save(ConsultationService::create(1, 'Première consultation', 'Analyse initiale', 60, 15_000, ConsultationMode::Both));
        $updated = $repository->save($saved->update('Consultation approfondie', null, 90, 20_000, ConsultationMode::Video));

        self::assertSame('Consultation approfondie', $repository->findById($saved->id ?? 0)?->title);
        self::assertCount(1, $repository->findByLawyerId(1, true));

        $repository->save($updated->deactivate());

        self::assertCount(0, $repository->findByLawyerId(1, true));
        self::assertCount(1, $repository->findByLawyerId(1, false));
    }
}
