<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Port;

use App\Domain\Lawyer\LawyerProfile;
use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Application\Lawyer\Search\LawyerSearchResult;

interface LawyerProfileRepository
{
    public function findById(int $id): ?LawyerProfile;

    public function findByUserId(int $userId): ?LawyerProfile;

    public function registrationNumberIsUsed(string $registrationNumber, ?int $exceptProfileId = null): bool;

    public function save(LawyerProfile $profile): LawyerProfile;

    /** @return list<LawyerSearchResult|array<string, mixed>> */
    public function search(LawyerSearchCriteria $criteria): array;

    /** @return array{total: int, points: list<array{float, float, int}>} */
    public function map(LawyerSearchCriteria $criteria): array;
}
