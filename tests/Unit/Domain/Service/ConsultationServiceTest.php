<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Service;

use App\Domain\Service\ConsultationMode;
use App\Domain\Service\ConsultationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConsultationServiceTest extends TestCase
{
    public function testItCreatesAndDeactivatesAService(): void
    {
        $service = ConsultationService::create(1, 'Première consultation', null, 60, 15_000, ConsultationMode::Both);

        self::assertTrue($service->active);
        self::assertFalse($service->deactivate()->active);
        self::assertTrue($service->deactivate()->activate()->active);
    }

    public function testItRejectsAnInvalidDuration(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConsultationService::create(1, 'Consultation', null, 17, 10_000, ConsultationMode::Video);
    }

    public function testItRejectsANegativePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConsultationService::create(1, 'Consultation', null, 30, -1, ConsultationMode::InPerson);
    }
}
