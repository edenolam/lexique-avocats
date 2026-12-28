<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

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
    public function search(?string $city, ?string $specialty, int $offset, int $limit): array
    {
        if (!is_file($this->file) || $limit <= 0) {
            return [];
        }
        $db = new PDO('sqlite:' . $this->file);
        $db->exec('PRAGMA query_only = ON');
        $sql = 'SELECT * FROM directory WHERE 1=1';
        $params = [];
        if (trim($city ?? '') !== '') {
            $sql .= ' AND city_key = ?';
            $params[] = str_replace('-', ' ', mb_strtoupper(trim((string) $city)));
        }
        if ($specialty !== null) {
            $sql .= " AND instr('|' || specialties || '|', ?) > 0";
            $params[] = '|' . (self::SPECIALTIES[$specialty] ?? $specialty) . '|';
        }
        $statement = $db->prepare($sql . " ORDER BY last_name, first_name, rowid LIMIT $limit OFFSET $offset");
        $statement->execute($params);
        $items = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'source' => 'CNB',
                'snapshot' => $row['snapshot'],
                'bar_name' => $row['bar_name'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'address' => ['city' => $row['city'], 'postal_code' => $row['postal_code']],
                'specialties' => $row['specialties'] === '' ? [] : explode('|', $row['specialties']),
            ];
        }
        return $items;
    }
}
