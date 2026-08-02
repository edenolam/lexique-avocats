<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use App\Application\Lawyer\Port\SpecialtyRepository;
use PDO;

final readonly class PdoSpecialtyRepository implements SpecialtyRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function all(): array
    {
        $rows = $this->connection->query('SELECT id, name, slug FROM specialties ORDER BY name')->fetchAll();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
        ], $rows);
    }
}
