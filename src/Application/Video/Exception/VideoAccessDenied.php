<?php

declare(strict_types=1);

namespace App\Application\Video\Exception;

use DomainException;

final class VideoAccessDenied extends DomainException
{
    public function __construct(string $message = 'Accès à la visioconférence refusé.')
    {
        parent::__construct($message);
    }
}
