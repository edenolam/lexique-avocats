<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Lawyer;

use App\Domain\Lawyer\LawyerProfile;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Lawyer\Persistence\PdoLawyerProfileRepository;
use App\Application\Lawyer\Search\LawyerSearchCriteria;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoLawyerProfileRepositoryTest extends TestCase
{
    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
        $root = dirname(__DIR__, 4);
        $this->connection->exec((string) file_get_contents($root . '/database/migrations/001_initial_schema.sql'));
        $this->connection->exec((string) file_get_contents($root . '/database/migrations/002_lawyer_profiles.sql'));
        $this->connection->exec((string) file_get_contents($root . '/database/migrations/003_profile_review.sql'));
        $this->connection->exec("INSERT INTO users (email, password_hash, role) VALUES ('avocat@example.com', 'hash', 'lawyer')");
    }

    public function testItPersistsAndUpdatesAProfileWithItsSpecialties(): void
    {
        $repository = new PdoLawyerProfileRepository($this->connection);
        $profile = LawyerProfile::create(1, 'Jeanne', 'Martin', 'Paris', 'BAR123', null, '1 rue de Paris', '75001', 'Paris', 48.86, 2.35, true, true, [1, 2]);

        $saved = $repository->save($profile);
        $updated = LawyerProfile::create(1, 'Jeanne', 'Martin', 'Paris', 'BAR123', 'Nouvelle biographie', '1 rue de Paris', '75001', 'Paris', 48.86, 2.35, true, false, [3])->withId($saved->id ?? 0);
        $repository->save($updated);
        $found = $repository->findByUserId(1);

        self::assertNotNull($found);
        self::assertSame('Nouvelle biographie', $found->biography);
        self::assertSame([3], $found->specialtyIds);
        self::assertFalse($found->acceptsInPerson);
        self::assertTrue($repository->registrationNumberIsUsed('BAR123'));
    }

    public function testItOnlyFindsPublishedProfilesAndCalculatesDistance(): void
    {
        $repository = new PdoLawyerProfileRepository($this->connection);
        $profile = LawyerProfile::create(1, 'Jeanne', 'Martin', 'Paris', 'BAR123', 'Biographie complète', '1 rue de Paris', '75001', 'Paris', 48.8566, 2.3522, true, true, [1]);
        $repository->save($profile);

        self::assertSame([], $repository->search(new LawyerSearchCriteria(city: 'Paris')));

        $published = $repository->save(($repository->findByUserId(1) ?? throw new \RuntimeException())->submit()->approve());
        $results = $repository->search(new LawyerSearchCriteria(specialtyId: 1, latitude: 48.85, longitude: 2.35, radiusKm: 10));

        self::assertCount(1, $results);
        self::assertSame($published->id, $results[0]->profile->id);
        self::assertNotNull($results[0]->distanceKm);
        self::assertLessThan(1.0, $results[0]->distanceKm);
    }
}
