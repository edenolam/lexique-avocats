<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Security;

use App\Application\Video\Exception\VideoAccessDenied;
use App\Application\Video\Port\VideoAccessTokenSigner;
use DateTimeImmutable;

final readonly class HmacVideoAccessTokenSigner implements VideoAccessTokenSigner
{
    public function __construct(private string $secret)
    {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('Le secret vidéo doit contenir au moins 32 caractères.');
        }
    }

    public function issue(int $appointmentId, int $userId, string $roomId, DateTimeImmutable $expiresAt): string
    {
        $payload = self::encode(json_encode([
            'appointment_id' => $appointmentId,
            'user_id' => $userId,
            'room_id' => $roomId,
            'expires_at' => $expiresAt->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
        $signature = self::encode(hash_hmac('sha256', $payload, $this->secret, true));

        return $payload . '.' . $signature;
    }

    public function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new VideoAccessDenied('Jeton vidéo invalide.');
        }
        [$payload, $signature] = $parts;
        $expected = self::encode(hash_hmac('sha256', $payload, $this->secret, true));
        if (!hash_equals($expected, $signature)) {
            throw new VideoAccessDenied('Jeton vidéo invalide.');
        }
        try {
            $decoded = json_decode(self::decode($payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new VideoAccessDenied('Jeton vidéo invalide.');
        }
        if (
            !is_array($decoded)
            || !is_int($decoded['appointment_id'] ?? null)
            || !is_int($decoded['user_id'] ?? null)
            || !is_string($decoded['room_id'] ?? null)
            || !is_int($decoded['expires_at'] ?? null)
            || $decoded['expires_at'] < time()
        ) {
            throw new VideoAccessDenied('Le jeton vidéo a expiré ou est invalide.');
        }

        return $decoded;
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new VideoAccessDenied('Jeton vidéo invalide.');
        }

        return $decoded;
    }
}
