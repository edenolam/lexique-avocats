<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Profile;

use App\Application\Lawyer\Port\SpecialtyRepository;

final readonly class ListSpecialties
{
    public function __construct(private SpecialtyRepository $specialties)
    {
    }

    /** @return list<array{id: int, name: string, slug: string}> */
    public function execute(): array
    {
        return $this->specialties->all();
    }
}
