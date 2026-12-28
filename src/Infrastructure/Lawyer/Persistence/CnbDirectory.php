<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Presentation\Http\LawyerUrl;
use PDO;

final readonly class CnbDirectory
{
    private const SPECIALTIES = [
        'Droit de la famille' => 'Droit de la famille, des personnes et de leur patrimoine',
        'Droit fiscal' => 'Droit fiscal et droit douanier',
        'Droit des affaires' => 'Droit commercial, des affaires et de la concurrence',
        'Droit des étrangers' => 'Droit des étrangers et de la nationalité',
    ];

    public function __construct(private string $file)
    {
    }

    /** @return list<array<string, mixed>> */
    public function search(LawyerSearchCriteria $criteria, ?string $specialty, int $offset, int $limit): array
    {
        if (!is_file($this->file) || $limit <= 0) {
            return [];
        }
        [$db, $sql, $params, $order] = $this->query($criteria, $specialty);
        $statement = $db->prepare($sql . " ORDER BY $order LIMIT $limit OFFSET $offset");
        $statement->execute($params);
        $items = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'source' => 'CNB',
                'profile_url' => isset($row['public_id']) ? LawyerUrl::path(
                    $row['first_name'],
                    $row['last_name'],
                    $row['city'],
                    'c' . $row['public_id']
                ) : null,
                'snapshot' => $row['snapshot'],
                'bar_name' => $row['bar_name'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'oath_date' => $row['oath_date'] ?? null,
                'languages' => $row['languages'] ?? null,
                'address' => [
                    'line' => $row['street'] ?? null,
                    'city' => $row['city'], 'postal_code' => $row['postal_code'],
                    'latitude' => $row['latitude'], 'longitude' => $row['longitude'],
                ],
                'distance_km' => $row['distance_km'] === null ? null : round((float) $row['distance_km'], 2),
                'specialties' => $row['specialties'] === '' ? [] : explode('|', $row['specialties']),
            ];
        }
        return $items;
    }

    /** @return \Generator<int, array{?float, ?float, int}> */
    public function positions(LawyerSearchCriteria $criteria, ?string $specialty): \Generator
    {
        if (!is_file($this->file)) {
            return;
        }
        [$db, $sql, $params] = $this->query($criteria, $specialty, true);
        $statement = $db->prepare("SELECT latitude, longitude, COUNT(*) FROM ($sql) GROUP BY latitude, longitude");
        $statement->execute($params);
        while ($row = $statement->fetch(PDO::FETCH_NUM)) {
            yield [$row[0], $row[1], (int) $row[2]];
        }
    }

    /** @return array{PDO, string, list<float|string>, string} */
    private function query(LawyerSearchCriteria $criteria, ?string $specialty, bool $map = false): array
    {
        $dsn = 'sqlite:' . $this->file;
        $db = PHP_VERSION_ID >= 80400 ? new \Pdo\Sqlite($dsn) : new PDO($dsn);
        $db->exec('PRAGMA query_only = ON');
        $city = $criteria->city;
        $params = [];
        $columns = $map ? 'latitude, longitude' : '*';
        $sql = 'SELECT ' . $columns . ', NULL AS distance_km FROM directory WHERE 1=1';
        $order = 'last_name, first_name, rowid';
        $latitude = $criteria->latitude;
        $longitude = $criteria->longitude;
        if ($latitude !== null && $longitude !== null) {
            $distance = static fn (float $lat, float $lon): float =>
                PdoLawyerProfileRepository::distanceKm($latitude, $longitude, $lat, $lon);
            if ($db instanceof \Pdo\Sqlite) {
                $db->createFunction('km', $distance, 2);
            } else {
                $db->sqliteCreateFunction('km', $distance, 2);
            }
            $sql = 'SELECT ' . $columns . ', km(latitude,longitude) AS distance_km FROM directory
                    WHERE latitude IS NOT NULL AND longitude IS NOT NULL';
            if ($criteria->radiusKm !== null) {
                $sql .= ' AND latitude BETWEEN ? AND ? AND distance_km <= CAST(? AS REAL)';
                $params = [$latitude - $criteria->radiusKm / 110, $latitude + $criteria->radiusKm / 110, $criteria->radiusKm];
            }
            $order = 'distance_km, ' . $order;
        }
        foreach ($criteria->terms() as $term) {
            $sql .= ' AND instr(name_key, ?) > 0';
            $params[] = $term;
        }
        if (trim($city ?? '') !== '') {
            $sql .= ' AND city_key = ?';
            $params[] = LawyerSearchCriteria::key((string) $city);
        }
        if ($specialty !== null) {
            $sql .= " AND instr('|' || specialties || '|', ?) > 0";
            $params[] = '|' . (self::SPECIALTIES[$specialty] ?? $specialty) . '|';
        }
        if ($criteria->officeLat !== null && $criteria->officeLon !== null) {
            $sql .= ' AND latitude = ? AND longitude = ?';
            $params[] = $criteria->officeLat;
            $params[] = $criteria->officeLon;
        }
        return [$db, $sql, $params, $order];
    }
}
