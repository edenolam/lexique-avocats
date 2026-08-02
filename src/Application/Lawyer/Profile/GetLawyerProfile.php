<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Profile;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Lawyer\LawyerProfile;
use App\Domain\Lawyer\ProfileStatus;
use App\Domain\Identity\Role;

final readonly class GetLawyerProfile
{
    public function __construct(
        private LawyerProfileRepository $profiles,
        private GetCurrentUser $getCurrentUser,
    ) {
    }

    public function execute(int $id): LawyerProfile
    {
        $profile = $this->profiles->findById($id) ?? throw new ProfileNotFound();
        $user = $this->getCurrentUser->execute();
        $canViewDraft = $user !== null && ($user->id === $profile->userId || $user->role === Role::Admin);
        if ($profile->status !== ProfileStatus::Published && !$canViewDraft) {
            throw new ProfileNotFound();
        }

        return $profile;
    }
}
