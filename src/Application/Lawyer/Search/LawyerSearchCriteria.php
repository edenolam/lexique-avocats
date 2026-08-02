<?php

declare(strict_types=1);

namespace App\Application\Lawyer\Search;

use InvalidArgumentException;

final readonly class LawyerSearchCriteria
{
    public function __construct(
        public ?string $city = null,
        public ?int $specialtyId = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?float $radiusKm = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
        if (($latitude === null) !== ($longitude === null)) {
            throw new InvalidArgumentException('La latitude et la longitude doivent être fournies ensemble.');
        }
        if ($latitude !== null && ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180)) {
            throw new InvalidArgumentException('Les coordonnées de recherche sont invalides.');
        }
        if ($radiusKm !== null && ($latitude === null || $radiusKm <= 0 || $radiusKm > 300)) {
            throw new InvalidArgumentException('Le rayon doit être compris entre 0 et 300 km et accompagné de coordonnées.');
        }
        if ($specialtyId !== null && $specialtyId <= 0) {
            throw new InvalidArgumentException('La spécialité est invalide.');
        }
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('La pagination est invalide.');
        }
    }
}
