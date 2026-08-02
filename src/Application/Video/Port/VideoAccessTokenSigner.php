<?php

declare(strict_types=1);

namespace App\Application\Video\Port;

use DateTimeImmutable;

interface VideoAccessTokenSigner
{
    public function issue(int $appointmentId, int $userId, string $roomId, DateTimeImmutable $expiresAt): string;

    /** @return array{appointment_id: int, user_id: int, room_id: string, expires_at: int} */
    public function verify(string $token): array;
}
