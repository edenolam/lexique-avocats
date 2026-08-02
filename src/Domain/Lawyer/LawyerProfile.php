<?php

declare(strict_types=1);

namespace App\Domain\Lawyer;

use InvalidArgumentException;

final readonly class LawyerProfile
{
    /** @param list<int> $specialtyIds */
    private function __construct(
        public ?int $id,
        public int $userId,
        public string $firstName,
        public string $lastName,
        public string $barName,
        public string $registrationNumber,
        public ?string $biography,
        public string $addressLine,
        public string $postalCode,
        public string $city,
        public ?float $latitude,
        public ?float $longitude,
        public bool $acceptsVideo,
        public bool $acceptsInPerson,
        public array $specialtyIds,
        public ProfileStatus $status,
        public ?string $rejectionReason,
    ) {
    }

    /** @param list<int> $specialtyIds */
    public static function create(
        int $userId,
        string $firstName,
        string $lastName,
        string $barName,
        string $registrationNumber,
        ?string $biography,
        string $addressLine,
        string $postalCode,
        string $city,
        ?float $latitude,
        ?float $longitude,
        bool $acceptsVideo,
        bool $acceptsInPerson,
        array $specialtyIds,
    ): self {
        self::validate($firstName, $lastName, $barName, $registrationNumber, $addressLine, $postalCode, $city, $latitude, $longitude, $acceptsVideo, $acceptsInPerson, $specialtyIds);

        return new self(
            null,
            $userId,
            trim($firstName),
            trim($lastName),
            trim($barName),
            trim($registrationNumber),
            self::nullableTrim($biography),
            trim($addressLine),
            trim($postalCode),
            trim($city),
            $latitude,
            $longitude,
            $acceptsVideo,
            $acceptsInPerson,
            array_values(array_unique($specialtyIds)),
            ProfileStatus::Draft,
            null,
        );
    }

    /** @param list<int> $specialtyIds */
    public static function reconstitute(
        int $id,
        int $userId,
        string $firstName,
        string $lastName,
        string $barName,
        string $registrationNumber,
        ?string $biography,
        string $addressLine,
        string $postalCode,
        string $city,
        ?float $latitude,
        ?float $longitude,
        bool $acceptsVideo,
        bool $acceptsInPerson,
        array $specialtyIds,
        ProfileStatus $status,
        ?string $rejectionReason = null,
    ): self {
        self::validate($firstName, $lastName, $barName, $registrationNumber, $addressLine, $postalCode, $city, $latitude, $longitude, $acceptsVideo, $acceptsInPerson, $specialtyIds);

        return new self($id, $userId, $firstName, $lastName, $barName, $registrationNumber, $biography, $addressLine, $postalCode, $city, $latitude, $longitude, $acceptsVideo, $acceptsInPerson, $specialtyIds, $status, $rejectionReason);
    }

    public function withId(int $id): self
    {
        return $this->copy(id: $id);
    }

    public function submit(): self
    {
        if (!in_array($this->status, [ProfileStatus::Draft, ProfileStatus::Rejected], true)) {
            throw new \DomainException('Seule une fiche en brouillon ou rejetée peut être soumise.');
        }
        if ($this->biography === null || $this->specialtyIds === [] || $this->latitude === null) {
            throw new \DomainException('La biographie, une spécialité et la géolocalisation sont requises avant soumission.');
        }

        return $this->copy(status: ProfileStatus::PendingApproval, rejectionReason: null);
    }

    public function approve(): self
    {
        if ($this->status !== ProfileStatus::PendingApproval) {
            throw new \DomainException('Seule une fiche en attente peut être approuvée.');
        }

        return $this->copy(status: ProfileStatus::Published, rejectionReason: null);
    }

    public function reject(string $reason): self
    {
        if ($this->status !== ProfileStatus::PendingApproval) {
            throw new \DomainException('Seule une fiche en attente peut être rejetée.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Le motif du rejet est obligatoire.');
        }

        return $this->copy(status: ProfileStatus::Rejected, rejectionReason: trim($reason));
    }

    private function copy(
        ?int $id = null,
        ?ProfileStatus $status = null,
        ?string $rejectionReason = null,
    ): self {
        return new self(
            $id ?? $this->id,
            $this->userId,
            $this->firstName,
            $this->lastName,
            $this->barName,
            $this->registrationNumber,
            $this->biography,
            $this->addressLine,
            $this->postalCode,
            $this->city,
            $this->latitude,
            $this->longitude,
            $this->acceptsVideo,
            $this->acceptsInPerson,
            $this->specialtyIds,
            $status ?? $this->status,
            $rejectionReason,
        );
    }

    /** @param list<int> $specialtyIds */
    private static function validate(
        string $firstName,
        string $lastName,
        string $barName,
        string $registrationNumber,
        string $addressLine,
        string $postalCode,
        string $city,
        ?float $latitude,
        ?float $longitude,
        bool $acceptsVideo,
        bool $acceptsInPerson,
        array $specialtyIds,
    ): void {
        foreach ([$firstName, $lastName, $barName, $registrationNumber, $addressLine, $postalCode, $city] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Les informations obligatoires de la fiche doivent être renseignées.');
            }
        }
        if (($latitude === null) !== ($longitude === null)) {
            throw new InvalidArgumentException('La latitude et la longitude doivent être fournies ensemble.');
        }
        if ($latitude !== null && ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180)) {
            throw new InvalidArgumentException('Les coordonnées géographiques sont invalides.');
        }
        if (!$acceptsVideo && !$acceptsInPerson) {
            throw new InvalidArgumentException('Au moins un mode de consultation doit être proposé.');
        }
        foreach ($specialtyIds as $specialtyId) {
            if ($specialtyId <= 0) {
                throw new InvalidArgumentException('Les identifiants de spécialité sont invalides.');
            }
        }
    }

    private static function nullableTrim(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
