<?php

declare(strict_types=1);

namespace App\Application\Admin\Port;

use App\Application\Admin\Query\PaginatedResult;

interface AdminReadRepository
{
    /** @return array<string, int> */
    public function dashboard(): array;
    public function users(int $page, int $perPage, ?string $role): PaginatedResult;
    public function lawyers(int $page, int $perPage, ?string $status): PaginatedResult;
    public function appointments(int $page, int $perPage, ?string $status): PaginatedResult;
    public function payments(int $page, int $perPage, ?string $status): PaginatedResult;
}
