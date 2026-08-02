<?php

declare(strict_types=1);

namespace App\Application\Service\Manage;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Application\Service\Exception\ServiceNotFound;
use App\Application\Service\Port\ConsultationServiceRepository;
use App\Domain\Identity\Role;
use App\Domain\Lawyer\LawyerProfile;
use App\Domain\Service\ConsultationMode;
use App\Domain\Service\ConsultationService;
use InvalidArgumentException;

final readonly class ManageConsultationServices
{
    public function __construct(
        private GetCurrentUser $currentUser,
        private LawyerProfileRepository $profiles,
        private ConsultationServiceRepository $services,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): ConsultationService
    {
        $profile = $this->ownedProfile();
        $service = ConsultationService::create(
            $profile->id ?? throw new \LogicException('Fiche non persistée.'),
            self::string($data, 'title'),
            self::nullableString($data, 'description'),
            self::integer($data, 'duration_minutes'),
            self::integer($data, 'price_cents'),
            self::mode($data),
        );
        self::assertCompatibleMode($profile, $service->mode);

        return $this->services->save($service);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): ConsultationService
    {
        $service = $this->ownedService($id);

        $updated = $service->update(
            self::string($data, 'title'),
            self::nullableString($data, 'description'),
            self::integer($data, 'duration_minutes'),
            self::integer($data, 'price_cents'),
            self::mode($data),
        );
        self::assertCompatibleMode($this->ownedProfile(), $updated->mode);

        return $this->services->save($updated);
    }

    public function deactivate(int $id): ConsultationService
    {
        return $this->services->save($this->ownedService($id)->deactivate());
    }

    public function activate(int $id): ConsultationService
    {
        return $this->services->save($this->ownedService($id)->activate());
    }

    /** @return list<ConsultationService> */
    public function mine(): array
    {
        $profile = $this->ownedProfile();

        return $this->services->findByLawyerId($profile->id ?? 0, false);
    }

    private function ownedService(int $id): ConsultationService
    {
        $profile = $this->ownedProfile();
        $service = $this->services->findById($id) ?? throw new ServiceNotFound();
        if ($service->lawyerId !== $profile->id) {
            throw new AccessDenied('Cette prestation appartient à un autre avocat.');
        }

        return $service;
    }

    private function ownedProfile(): LawyerProfile
    {
        $user = $this->currentUser->execute();
        if ($user === null || $user->role !== Role::Lawyer || $user->id === null) {
            throw new AccessDenied('Un compte avocat connecté est requis.');
        }

        return $this->profiles->findByUserId($user->id) ?? throw new ProfileNotFound();
    }

    /** @param array<string, mixed> $data */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Le champ « %s » est obligatoire.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException(sprintf('Le champ « %s » doit être une chaîne.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function integer(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value)) {
            throw new InvalidArgumentException(sprintf('Le champ « %s » doit être un entier.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function mode(array $data): ConsultationMode
    {
        $value = self::string($data, 'mode');

        return ConsultationMode::tryFrom($value) ?? throw new InvalidArgumentException('Le mode de consultation est invalide.');
    }

    private static function assertCompatibleMode(LawyerProfile $profile, ConsultationMode $mode): void
    {
        if (($mode->allowsVideo() && !$profile->acceptsVideo) || ($mode->allowsInPerson() && !$profile->acceptsInPerson)) {
            throw new InvalidArgumentException('Le mode de la prestation n’est pas activé sur la fiche avocat.');
        }
    }
}
