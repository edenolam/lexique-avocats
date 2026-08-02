<?php

declare(strict_types=1);

namespace App\Domain\Identity;

enum Role: string
{
    case Client = 'client';
    case Lawyer = 'lawyer';
    case Admin = 'admin';

    public function canSelfRegister(): bool
    {
        return $this !== self::Admin;
    }
}
