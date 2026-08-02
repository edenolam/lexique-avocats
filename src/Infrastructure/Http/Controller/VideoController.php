<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Video\Access\ManageVideoAccess;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class VideoController
{
    public function __construct(private ManageVideoAccess $videoAccess)
    {
    }

    public function requestAccess(Request $request): Response
    {
        $access = $this->videoAccess->requestAccess($this->routeId($request));

        return Response::json([
            'join_url' => '/video/join?token=' . rawurlencode($access['token']),
            'expires_at' => $access['expires_at'],
        ]);
    }

    public function join(Request $request): Response
    {
        $token = $request->query['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new InvalidArgumentException('Le jeton vidéo est obligatoire.');
        }

        return Response::json(['room' => $this->videoAccess->join($token)]);
    }

    private function routeId(Request $request): int
    {
        $value = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($value) || (int) $value <= 0) {
            throw new InvalidArgumentException('L’identifiant du rendez-vous est invalide.');
        }
        return (int) $value;
    }
}
