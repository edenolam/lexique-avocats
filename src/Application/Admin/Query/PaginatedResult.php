<?php

declare(strict_types=1);

namespace App\Application\Admin\Query;

final readonly class PaginatedResult
{
    /** @param list<array<string, mixed>> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage)
    {
    }
}
