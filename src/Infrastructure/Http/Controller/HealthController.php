<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Health\CheckHealth;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;

final readonly class HealthController
{
    public function __construct(private CheckHealth $checkHealth)
    {
    }

    public function __invoke(Request $request): Response
    {
        return Response::json($this->checkHealth->execute());
    }
}
