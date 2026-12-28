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
        public ?string $name = null,
        public ?float $officeLat = null,
        public ?float $officeLon = null,
    ) {
        if (
            ($officeLat === null) !== ($officeLon === null)
            || abs($officeLat ?? 0) > 90 || abs($officeLon ?? 0) > 180
        ) {
            throw new InvalidArgumentException('Les coordonnées du cabinet sont invalides.');
        }
        if (mb_strlen($name ?? '') > 100 || ($name !== null && trim($name) !== '' && !self::key($name))) {
            throw new InvalidArgumentException('Le nom recherché est invalide.');
        }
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

    public static function key(string $text): string
    {
        $text = strtr(mb_strtoupper($text), [
            'Œ' => 'OE', 'Æ' => 'AE', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A',
            'Ç' => 'C', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Î' => 'I', 'Ï' => 'I',
            'Í' => 'I', 'Ô' => 'O', 'Ö' => 'O', 'Ó' => 'O', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ú' => 'U', 'Ÿ' => 'Y', 'Ñ' => 'N',
        ]);
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', $text));
    }

    /** @return list<string> */
    public function terms(): array
    {
        $key = self::key($this->name ?? '');
        return $key === '' ? [] : explode(' ', $key);
    }
}
