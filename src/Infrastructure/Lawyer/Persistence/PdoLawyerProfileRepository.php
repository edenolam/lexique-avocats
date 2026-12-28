<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Application\Lawyer\Search\LawyerSearchResult;
use App\Domain\Lawyer\LawyerProfile;
use App\Domain\Lawyer\ProfileStatus;
use InvalidArgumentException;
use PDO;
use Throwable;

final readonly class PdoLawyerProfileRepository implements LawyerProfileRepository
{
    public function __construct(private PDO $connection, private ?CnbDirectory $directory = null)
    {
    }

    public function findById(int $id): ?LawyerProfile
    {
        return $this->findOne('l.id = :value', $id);
    }

    public function findByUserId(int $userId): ?LawyerProfile
    {
        return $this->findOne('l.user_id = :value', $userId);
    }

    public function registrationNumberIsUsed(string $registrationNumber, ?int $exceptProfileId = null): bool
    {
        $sql = 'SELECT 1 FROM lawyers WHERE registration_number = :number';
        $parameters = ['number' => $registrationNumber];
        if ($exceptProfileId !== null) {
            $sql .= ' AND id != :id';
            $parameters['id'] = $exceptProfileId;
        }
        $statement = $this->connection->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    public function save(LawyerProfile $profile): LawyerProfile
    {
        $this->assertSpecialtiesExist($profile->specialtyIds);
        $this->connection->beginTransaction();
        try {
            if ($profile->id === null) {
                $this->insert($profile);
                $profile = $profile->withId((int) $this->connection->lastInsertId());
            } else {
                $this->update($profile);
                $statement = $this->connection->prepare('DELETE FROM lawyer_specialties WHERE lawyer_id = :id');
                $statement->execute(['id' => $profile->id]);
            }
            $statement = $this->connection->prepare('INSERT INTO lawyer_specialties (lawyer_id, specialty_id) VALUES (:lawyer_id, :specialty_id)');
            foreach ($profile->specialtyIds as $specialtyId) {
                $statement->execute(['lawyer_id' => $profile->id, 'specialty_id' => $specialtyId]);
            }
            $this->connection->commit();

            return $profile;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    public function search(LawyerSearchCriteria $criteria): array
    {
        $results = $this->published($criteria);
        $offset = ($criteria->page - 1) * $criteria->perPage;
        $page = array_slice($results, $offset, $criteria->perPage);
        if ($this->directory === null || count($page) === $criteria->perPage) {
            return $page;
        }
        $specialty = $this->specialty($criteria);
        if ($specialty === false) {
            return $page;
        }
        return array_merge($page, $this->directory->search(
            $criteria,
            $specialty,
            max(0, $offset - count($results)),
            $criteria->perPage - count($page),
        ));
    }

    /** @return array{total: int, points: list<array{float, float, int}>} */
    public function map(LawyerSearchCriteria $criteria): array
    {
        $positions = [];
        $total = 0;
        $specialty = $this->specialty($criteria);
        if ($this->directory !== null && $specialty !== false) {
            foreach ($this->directory->positions($criteria, $specialty) as [$lat, $lon, $count]) {
                $total += $count;
                if ($lat !== null && $lon !== null) {
                    $positions["$lat,$lon"] = [$lat, $lon, $count];
                }
            }
        }
        foreach ($this->published($criteria) as $result) {
            ++$total;
            $lat = $result->profile->latitude;
            $lon = $result->profile->longitude;
            if ($lat !== null && $lon !== null) {
                $positions["$lat,$lon"] ??= [$lat, $lon, 0];
                ++$positions["$lat,$lon"][2];
            }
        }

        return ['total' => $total, 'points' => array_values($positions)];
    }

    private function specialty(LawyerSearchCriteria $criteria): string|false|null
    {
        if ($criteria->specialtyId === null) {
            return null;
        }
        $lookup = $this->connection->prepare('SELECT name FROM specialties WHERE id = ?');
        $lookup->execute([$criteria->specialtyId]);
        $name = $lookup->fetchColumn();
        return is_string($name) ? $name : false;
    }

    /** @return list<LawyerSearchResult> */
    private function published(LawyerSearchCriteria $criteria): array
    {
        $sql = "SELECT l.id FROM lawyers l WHERE l.status = 'published'";
        $parameters = [];
        if ($criteria->city !== null && trim($criteria->city) !== '') {
            $sql .= ' AND LOWER(l.city) = LOWER(:city)';
            $parameters['city'] = trim($criteria->city);
        }
        if ($criteria->specialtyId !== null) {
            $sql .= ' AND EXISTS (SELECT 1 FROM lawyer_specialties ls WHERE ls.lawyer_id = l.id AND ls.specialty_id = :specialty_id)';
            $parameters['specialty_id'] = $criteria->specialtyId;
        }
        $sql .= ' ORDER BY l.last_name, l.first_name, l.id';
        $statement = $this->connection->prepare($sql);
        $statement->execute($parameters);

        $terms = $criteria->terms();
        $results = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $profile = $this->findById((int) $id);
            if ($profile === null) {
                continue;
            }
            foreach ($terms as $term) {
                if (!str_contains(LawyerSearchCriteria::key($profile->firstName . ' ' . $profile->lastName), $term)) {
                    continue 2;
                }
            }
            if ($criteria->latitude !== null && ($profile->latitude === null || $profile->longitude === null)) {
                continue;
            }
            if (
                $criteria->officeLat !== null
                && ($criteria->officeLat !== $profile->latitude || $criteria->officeLon !== $profile->longitude)
            ) {
                continue;
            }
            $distance = null;
            if ($criteria->latitude !== null) {
                $distance = self::distanceKm($criteria->latitude, $criteria->longitude ?? 0.0, $profile->latitude, $profile->longitude ?? 0.0);
                if ($criteria->radiusKm !== null && $distance > $criteria->radiusKm) {
                    continue;
                }
            }
            $results[] = new LawyerSearchResult($profile, $distance === null ? null : round($distance, 2));
        }
        if ($criteria->latitude !== null) {
            usort($results, static fn (LawyerSearchResult $a, LawyerSearchResult $b): int => ($a->distanceKm ?? INF) <=> ($b->distanceKm ?? INF));
        }

        return $results;
    }

    private function findOne(string $condition, int $value): ?LawyerProfile
    {
        $statement = $this->connection->prepare('SELECT l.* FROM lawyers l WHERE ' . $condition);
        $statement->execute(['value' => $value]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $specialties = $this->connection->prepare('SELECT specialty_id FROM lawyer_specialties WHERE lawyer_id = :id ORDER BY specialty_id');
        $specialties->execute(['id' => $row['id']]);

        return LawyerProfile::reconstitute(
            (int) $row['id'],
            (int) $row['user_id'],
            (string) $row['first_name'],
            (string) $row['last_name'],
            (string) $row['bar_name'],
            (string) $row['registration_number'],
            $row['biography'] === null ? null : (string) $row['biography'],
            (string) $row['address_line'],
            (string) $row['postal_code'],
            (string) $row['city'],
            $row['latitude'] === null ? null : (float) $row['latitude'],
            $row['longitude'] === null ? null : (float) $row['longitude'],
            (bool) $row['accepts_video'],
            (bool) $row['accepts_in_person'],
            array_map('intval', $specialties->fetchAll(PDO::FETCH_COLUMN)),
            ProfileStatus::from((string) $row['status']),
            $row['rejection_reason'] === null ? null : (string) $row['rejection_reason'],
        );
    }

    private function insert(LawyerProfile $profile): void
    {
        $statement = $this->connection->prepare('INSERT INTO lawyers
            (user_id, first_name, last_name, bar_name, registration_number, biography, address_line, postal_code, city, latitude, longitude, accepts_video, accepts_in_person, status, rejection_reason, created_at, updated_at)
            VALUES (:user_id, :first_name, :last_name, :bar_name, :registration_number, :biography, :address_line, :postal_code, :city, :latitude, :longitude, :accepts_video, :accepts_in_person, :status, :rejection_reason, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $statement->execute($this->parameters($profile));
    }

    private function update(LawyerProfile $profile): void
    {
        $statement = $this->connection->prepare('UPDATE lawyers SET
            first_name = :first_name, last_name = :last_name, bar_name = :bar_name,
            registration_number = :registration_number, biography = :biography,
            address_line = :address_line, postal_code = :postal_code, city = :city,
            latitude = :latitude, longitude = :longitude, accepts_video = :accepts_video,
            accepts_in_person = :accepts_in_person, status = :status,
            rejection_reason = :rejection_reason, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND user_id = :user_id');
        $parameters = $this->parameters($profile);
        $parameters['id'] = $profile->id;
        $statement->execute($parameters);
    }

    /** @return array<string, int|float|string|null> */
    private function parameters(LawyerProfile $profile): array
    {
        return [
            'user_id' => $profile->userId,
            'first_name' => $profile->firstName,
            'last_name' => $profile->lastName,
            'bar_name' => $profile->barName,
            'registration_number' => $profile->registrationNumber,
            'biography' => $profile->biography,
            'address_line' => $profile->addressLine,
            'postal_code' => $profile->postalCode,
            'city' => $profile->city,
            'latitude' => $profile->latitude,
            'longitude' => $profile->longitude,
            'accepts_video' => (int) $profile->acceptsVideo,
            'accepts_in_person' => (int) $profile->acceptsInPerson,
            'status' => $profile->status->value,
            'rejection_reason' => $profile->rejectionReason,
        ];
    }

    public static function distanceKm(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): float
    {
        $earthRadiusKm = 6371.0088;
        $latitudeDelta = deg2rad($latitudeB - $latitudeA);
        $longitudeDelta = deg2rad($longitudeB - $longitudeA);
        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin($longitudeDelta / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @param list<int> $ids */
    private function assertSpecialtiesExist(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->connection->prepare('SELECT COUNT(*) FROM specialties WHERE id IN (' . $placeholders . ')');
        $statement->execute($ids);
        if ((int) $statement->fetchColumn() !== count($ids)) {
            throw new InvalidArgumentException('Une ou plusieurs spécialités sont introuvables.');
        }
    }
}
