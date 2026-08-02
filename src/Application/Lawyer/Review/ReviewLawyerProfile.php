<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Review;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Identity\Role;
use App\Domain\Lawyer\LawyerProfile;

final readonly class ReviewLawyerProfile
{
    public function __construct(private GetCurrentUser $currentUser, private LawyerProfileRepository $profiles)
    {
    }

    public function approve(int $profileId): LawyerProfile
    {
        return $this->profiles->save($this->profileForAdmin($profileId)->approve());
    }

    public function reject(int $profileId, string $reason): LawyerProfile
    {
        return $this->profiles->save($this->profileForAdmin($profileId)->reject($reason));
    }

    private function profileForAdmin(int $profileId): LawyerProfile
    {
        $user = $this->currentUser->execute();
        if ($user === null || $user->role !== Role::Admin) {
            throw new AccessDenied('Un compte administrateur est requis.');
        }

        return $this->profiles->findById($profileId) ?? throw new ProfileNotFound();
    }
}
