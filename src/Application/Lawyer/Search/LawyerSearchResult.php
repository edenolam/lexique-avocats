<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Search;

use App\Domain\Lawyer\LawyerProfile;

final readonly class LawyerSearchResult
{
    public function __construct(
        public LawyerProfile $profile,
        public ?float $distanceKm,
    ) {
    }
}
