<?php

declare(strict_types=1);

namespace App\Infrastructure\Shared;

use App\Application\Shared\Port\Clock;
use DateTimeImmutable;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
