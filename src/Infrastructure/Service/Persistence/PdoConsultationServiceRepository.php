<?php

declare(strict_types=1);

namespace App\Infrastructure\Service\Persistence;

use App\Application\Service\Port\ConsultationServiceRepository;
use App\Domain\Service\ConsultationMode;
use App\Domain\Service\ConsultationService;
use PDO;

final readonly class PdoConsultationServiceRepository implements ConsultationServiceRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function findById(int $id): ?ConsultationService
    {
        $statement = $this->connection->prepare('SELECT * FROM consultation_services WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByLawyerId(int $lawyerId, bool $onlyActive): array
    {
        $sql = 'SELECT * FROM consultation_services WHERE lawyer_id = :lawyer_id';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY duration_minutes, price_cents, id';
        $statement = $this->connection->prepare($sql);
        $statement->execute(['lawyer_id' => $lawyerId]);

        return array_map($this->hydrate(...), $statement->fetchAll());
    }

    public function save(ConsultationService $service): ConsultationService
    {
        $parameters = [
            'lawyer_id' => $service->lawyerId,
            'title' => $service->title,
            'description' => $service->description,
            'duration_minutes' => $service->durationMinutes,
            'price_cents' => $service->priceCents,
            'mode' => $service->mode->value,
            'is_active' => (int) $service->active,
        ];
        if ($service->id === null) {
            $statement = $this->connection->prepare('INSERT INTO consultation_services
                (lawyer_id, title, description, duration_minutes, price_cents, mode, is_active)
                VALUES (:lawyer_id, :title, :description, :duration_minutes, :price_cents, :mode, :is_active)');
            $statement->execute($parameters);

            return $service->withId((int) $this->connection->lastInsertId());
        }
        $parameters['id'] = $service->id;
        $statement = $this->connection->prepare('UPDATE consultation_services SET
            title = :title, description = :description, duration_minutes = :duration_minutes,
            price_cents = :price_cents, mode = :mode, is_active = :is_active,
            updated_at = CURRENT_TIMESTAMP WHERE id = :id AND lawyer_id = :lawyer_id');
        $statement->execute($parameters);

        return $service;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): ConsultationService
    {
        return ConsultationService::reconstitute(
            (int) $row['id'],
            (int) $row['lawyer_id'],
            (string) $row['title'],
            $row['description'] === null ? null : (string) $row['description'],
            (int) $row['duration_minutes'],
            (int) $row['price_cents'],
            ConsultationMode::from((string) $row['mode']),
            (bool) $row['is_active'],
        );
    }
}
