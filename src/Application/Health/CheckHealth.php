<?php

declare(strict_types=1);

namespace App\Application\Health;

final readonly class CheckHealth
{
    /** @return array{status: string, application: string} */
    public function execute(): array
    {
        return ['status' => 'ok', 'application' => 'lexique-avocats'];
    }
}
