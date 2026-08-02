<?php

declare(strict_types=1);

namespace App\Application\Service\Port;

use App\Domain\Service\ConsultationService;

interface ConsultationServiceRepository
{
    public function findById(int $id): ?ConsultationService;

    /** @return list<ConsultationService> */
    public function findByLawyerId(int $lawyerId, bool $onlyActive): array;

    public function save(ConsultationService $service): ConsultationService;
}
