<?php

declare(strict_types=1);

namespace App\Application\Shared\Port;

use DateTimeImmutable;

interface Clock
{
    public function now(): DateTimeImmutable;
}
