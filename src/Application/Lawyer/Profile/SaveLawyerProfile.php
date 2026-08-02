<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Profile;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\RegistrationNumberAlreadyUsed;
use App\Application\Lawyer\Port\LawyerProfileRepository;
use App\Domain\Identity\Role;
use App\Domain\Lawyer\LawyerProfile;

final readonly class SaveLawyerProfile
{
    public function __construct(
        private GetCurrentUser $getCurrentUser,
        private LawyerProfileRepository $profiles,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function execute(array $data): LawyerProfile
    {
        $user = $this->getCurrentUser->execute();
        if ($user === null || $user->role !== Role::Lawyer || $user->id === null) {
            throw new AccessDenied('Un compte avocat connecté est requis.');
        }

        $existing = $this->profiles->findByUserId($user->id);
        $profile = LawyerProfile::create(
            $user->id,
            self::string($data, 'first_name'),
            self::string($data, 'last_name'),
            self::string($data, 'bar_name'),
            self::string($data, 'registration_number'),
            self::nullableString($data, 'biography'),
            self::string($data, 'address_line'),
            self::string($data, 'postal_code'),
            self::string($data, 'city'),
            self::nullableFloat($data, 'latitude'),
            self::nullableFloat($data, 'longitude'),
            self::boolean($data, 'accepts_video'),
            self::boolean($data, 'accepts_in_person'),
            self::integerList($data, 'specialty_ids'),
        );
        if ($existing !== null) {
            $profile = $profile->withId($existing->id ?? throw new \LogicException('Fiche non persistée.'));
        }
        if ($this->profiles->registrationNumberIsUsed($profile->registrationNumber, $profile->id)) {
            throw new RegistrationNumberAlreadyUsed();
        }

        return $this->profiles->save($profile);
    }

    /** @param array<string, mixed> $data */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Le champ « %s » est obligatoire.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Le champ « %s » doit être une chaîne.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function nullableFloat(array $data, string $key): ?float
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException(sprintf('Le champ « %s » doit être numérique.', $key));
        }
        return (float) $value;
    }

    /** @param array<string, mixed> $data */
    private static function boolean(array $data, string $key): bool
    {
        $value = $data[$key] ?? null;
        if (!is_bool($value)) {
            throw new \InvalidArgumentException(sprintf('Le champ « %s » doit être un booléen.', $key));
        }
        return $value;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<int>
     */
    private static function integerList(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (!is_array($value) || array_filter($value, 'is_int') !== $value) {
            throw new \InvalidArgumentException(sprintf('Le champ « %s » doit contenir des identifiants entiers.', $key));
        }
        return array_values($value);
    }
}
