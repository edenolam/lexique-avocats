<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Lawyer;

use App\Domain\Lawyer\LawyerProfile;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Lawyer\Persistence\PdoLawyerProfileRepository;
use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Infrastructure\Lawyer\Persistence\CnbDirectory;
use App\Infrastructure\Http\Controller\PublicDirectoryController;
use App\Presentation\Http\Request;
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

    public function testDirectoryFiltersWithoutGrantingAccountOrAppointmentAccess(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'directory');
        self::assertIsString($path);
        try {
            $db = new PDO('sqlite:' . $path);
            $db->exec('CREATE TABLE directory(bar_name,last_name,first_name,postal_code,city,city_key,specialties,snapshot,name_key,latitude REAL,longitude REAL)');
            $db->exec("INSERT INTO directory VALUES ('PARIS','TEST','Alice','75001','PARIS','PARIS','Droit pénal','2026-12-15','ALICE TEST',48.8,2.3)");
            $repository = new PdoLawyerProfileRepository($this->connection, new CnbDirectory($path));
            $items = $repository->search(new LawyerSearchCriteria(city: 'Paris', specialtyId: 2));
            self::assertCount(1, $items);
            self::assertSame('CNB', $items[0]['source']);
            self::assertArrayNotHasKey('id', $items[0]);
            self::assertSame([], $repository->search(new LawyerSearchCriteria(specialtyId: 1)));
            self::assertSame([], $repository->search(new LawyerSearchCriteria(page: 2)));
            $near = new LawyerSearchCriteria(latitude: 48.8, longitude: 2.3, radiusKm: 1, name: 'Tést ALI');
            self::assertSame(0.0, $repository->search($near)[0]['distance_km']);
            self::assertSame([], $repository->search(new LawyerSearchCriteria(name: 'Autre')));
            self::assertSame([], $repository->search(new LawyerSearchCriteria(latitude: 48.8, longitude: 2.8, radiusKm: 1)));
        } finally {
            unlink($path);
        }
    }

    public function testMapIgnoresPaginationAndGroupsMatchingOffices(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'map');
        self::assertIsString($path);
        try {
            $db = new PDO('sqlite:' . $path);
            $db->exec('CREATE TABLE directory(bar_name,last_name,first_name,postal_code,city,city_key,specialties,snapshot,name_key,latitude REAL,longitude REAL)');
            for ($i = 0; $i < 52; $i++) {
                $db->exec("INSERT INTO directory VALUES ('PARIS','TEST','Alice','75001','PARIS','PARIS','Droit pénal','2026-12-15','ALICE TEST',48.8,2.3)");
            }
            $db->exec("UPDATE directory SET latitude = NULL, longitude = NULL WHERE rowid = 1");
            $db->exec("INSERT INTO directory VALUES ('LYON','TEST','Marc','69001','LYON','LYON','','2026-12-15','MARC TEST',45.7,4.8)");
            $repository = new PdoLawyerProfileRepository($this->connection, new CnbDirectory($path));
            $criteria = new LawyerSearchCriteria(page: 3, perPage: 1, name: 'Alice', city: 'Paris', specialtyId: 2);
            self::assertSame(['total' => 52, 'points' => [[48.8, 2.3, 51]]], $repository->map($criteria));
            self::assertSame(53, $repository->map(new LawyerSearchCriteria())['total']);
            $near = new LawyerSearchCriteria(latitude: 48.8, longitude: 2.3, radiusKm: 1);
            self::assertSame(['total' => 51, 'points' => [[48.8, 2.3, 51]]], $repository->map($near));
            $office = new LawyerSearchCriteria(page: 2, perPage: 50, officeLat: 48.8, officeLon: 2.3);
            self::assertCount(1, $repository->search($office));
            self::assertSame([], $repository->map(new LawyerSearchCriteria(name: 'Inconnu'))['points']);
        } finally {
            unlink($path);
        }
    }

    public function testPublicProfileIsCanonicalAndExcludesDrafts(): void
    {
        $repository = new PdoLawyerProfileRepository($this->connection);
        $profile = LawyerProfile::create(1, 'Élise', "D’Arc", 'Paris', 'BAR123', '<script>alert(1)</script>', '1 rue de Paris', '75001', 'Paris', 48.86, 2.35, true, true, [1]);
        $saved = $repository->save($profile);
        $controller = new PublicDirectoryController($this->connection, '');
        $slug = 'elise-d-arc-paris-p' . $saved->id;
        $request = new Request('GET', '/avocats/' . $slug, routeParameters: ['slug' => $slug]);
        self::assertSame(404, $controller->show($request)->status);
        self::assertStringNotContainsString('sitemap-local', $controller->index($request)->body);
        $repository->save($saved->submit()->approve());
        $response = $controller->show($request);
        self::assertSame(200, $response->status);
        self::assertStringContainsString('rel="canonical"', $response->body);
        self::assertStringContainsString('application/ld+json', $response->body);
        self::assertStringNotContainsString('<script>alert', $response->body);
        $old = new Request('GET', '/avocats/ancien-p1', routeParameters: ['slug' => 'ancien-p1']);
        self::assertSame(301, $controller->show($old)->status);
        self::assertSame($request->path, $controller->show($old)->headers['Location']);
        $sitemap = $request->withRouteParameters(['slug' => 'sitemap-local-1.xml']);
        self::assertStringContainsString($request->path, $controller->show($sitemap)->body);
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

        self::assertSame(0, $repository->map(new LawyerSearchCriteria())['total']);
        $published = $repository->save(($repository->findByUserId(1) ?? throw new \RuntimeException())->submit()->approve());
        self::assertSame([[48.8566, 2.3522, 1]], $repository->map(new LawyerSearchCriteria())['points']);
        $results = $repository->search(new LawyerSearchCriteria(specialtyId: 1, latitude: 48.85, longitude: 2.35, radiusKm: 10));

        self::assertCount(1, $results);
        self::assertSame($published->id, $results[0]->profile->id);
        self::assertNotNull($results[0]->distanceKm);
        self::assertLessThan(1.0, $results[0]->distanceKm);
    }
}
