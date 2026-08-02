<?php

declare(strict_types=1);

namespace App\Domain\Identity\ValueObject;

use InvalidArgumentException;

final readonly class Email
{
    public string $value;

    public function __construct(string $value)
    {
        $normalized = strtolower(trim($value));
        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false || strlen($normalized) > 254) {
            throw new InvalidArgumentException('L’adresse e-mail est invalide.');
        }

        $this->value = $normalized;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
