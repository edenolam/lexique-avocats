<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Review;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Identity\Role;
use App\Domain\Lawyer\LawyerProfile;

final readonly class SubmitLawyerProfile
{
    public function __construct(private GetCurrentUser $currentUser, private LawyerProfileRepository $profiles)
    {
    }

    public function execute(): LawyerProfile
    {
        $user = $this->currentUser->execute();
        if ($user === null || $user->role !== Role::Lawyer || $user->id === null) {
            throw new AccessDenied('Un compte avocat connecté est requis.');
        }
        $profile = $this->profiles->findByUserId($user->id) ?? throw new ProfileNotFound();

        return $this->profiles->save($profile->submit());
    }
}
