<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Search;

use App\Application\Lawyer\Port\LawyerProfileRepository;

final readonly class SearchLawyers
{
    public function __construct(private LawyerProfileRepository $profiles)
    {
    }

    /** @return list<LawyerSearchResult|array<string, mixed>> */
    public function execute(LawyerSearchCriteria $criteria): array
    {
        return $this->profiles->search($criteria);
    }

    /** @return array{total: int, points: list<array{float, float, int}>} */
    public function map(LawyerSearchCriteria $criteria): array
    {
        return $this->profiles->map($criteria);
    }
}
