<?php

declare(strict_types=1);

namespace App\Application\Notification\Exception;

use DomainException;

final class NotificationNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('Notification introuvable.');
    }
}
