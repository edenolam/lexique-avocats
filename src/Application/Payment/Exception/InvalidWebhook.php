<?php

declare(strict_types=1);

namespace App\Application\Payment\Exception;

final class InvalidWebhook extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Signature du webhook invalide.');
    }
}
