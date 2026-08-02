<?php

declare(strict_types=1);

namespace App\Application\Payment\Exception;

final class PaymentNotFound extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Paiement introuvable.');
    }
}
