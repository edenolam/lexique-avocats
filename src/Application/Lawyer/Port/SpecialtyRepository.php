<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Port;

interface SpecialtyRepository
{
    /** @return list<array{id: int, name: string, slug: string}> */
    public function all(): array;
}
