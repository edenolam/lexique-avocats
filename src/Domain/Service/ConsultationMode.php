<?php

declare(strict_types=1);

namespace App\Domain\Service;

enum ConsultationMode: string
{
    case Video = 'video';
    case InPerson = 'in_person';
    case Both = 'both';

    public function allowsVideo(): bool
    {
        return $this !== self::InPerson;
    }

    public function allowsInPerson(): bool
    {
        return $this !== self::Video;
    }
}
