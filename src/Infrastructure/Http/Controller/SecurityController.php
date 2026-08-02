<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Infrastructure\Http\Security\CsrfTokenManager;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;

final readonly class SecurityController
{
    public function __construct(private CsrfTokenManager $csrfTokens)
    {
    }

    public function csrfToken(Request $request): Response
    {
        return Response::json(['csrf_token' => $this->csrfTokens->token()]);
    }
}
