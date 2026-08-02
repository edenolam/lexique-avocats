<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Lawyer;

use App\Domain\Lawyer\LawyerProfile;
use App\Domain\Lawyer\ProfileStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LawyerProfileTest extends TestCase
{
    public function testItCreatesAValidatedDraftProfile(): void
    {
        $profile = $this->profile();

        self::assertSame(ProfileStatus::Draft, $profile->status);
        self::assertSame([1, 2], $profile->specialtyIds);
    }

    public function testItRequiresAtLeastOneConsultationMode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->profile(false, false);
    }

    public function testItRejectsIncompleteCoordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LawyerProfile::create(1, 'Jeanne', 'Martin', 'Paris', 'ABC123', null, '1 rue de Paris', '75001', 'Paris', 48.8, null, true, true, []);
    }

    public function testItFollowsThePublicationWorkflow(): void
    {
        $pending = $this->profile()->submit();
        $rejected = $pending->reject('Justificatif manquant');
        $published = $rejected->submit()->approve();

        self::assertSame(ProfileStatus::PendingApproval, $pending->status);
        self::assertSame(ProfileStatus::Rejected, $rejected->status);
        self::assertSame('Justificatif manquant', $rejected->rejectionReason);
        self::assertSame(ProfileStatus::Published, $published->status);
        self::assertNull($published->rejectionReason);
    }

    private function profile(bool $video = true, bool $inPerson = true): LawyerProfile
    {
        return LawyerProfile::create(1, 'Jeanne', 'Martin', 'Paris', 'ABC123', 'Biographie', '1 rue de Paris', '75001', 'Paris', 48.86, 2.35, $video, $inPerson, [1, 2, 2]);
    }
}
