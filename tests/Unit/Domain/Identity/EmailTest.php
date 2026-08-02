<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Identity;

use App\Domain\Identity\ValueObject\Email;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testItNormalizesAValidEmail(): void
    {
        self::assertSame('personne@example.com', (new Email(' Personne@Example.COM '))->value);
    }

    public function testItRejectsAnInvalidEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Email('adresse-invalide');
    }
}
