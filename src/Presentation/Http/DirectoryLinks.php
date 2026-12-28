<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Infrastructure\Lawyer\Persistence\CnbDirectory;

final class DirectoryLinks
{
    public const HOME = '/avocats/france';

    public const HUBS = [
        '/avocats/villes' => 'Villes',
        '/avocats/specialites' => 'Spécialités',
        '/barreaux' => 'Barreaux',
    ];

    public static function slug(string $value): string
    {
        return strtolower(str_replace(' ', '-', LawyerSearchCriteria::key($value)));
    }

    /** @param array<string, mixed> $row
     * @return array<string, array{string,string}>
     */
    public static function categories(array $row): array
    {
        $links = [];
        $city = $row['city_key'] ?? explode(' CEDEX', LawyerSearchCriteria::key($row['city']))[0];
        $citySlug = self::slug($city);
        $bar = $row['bar_name'];
        if (self::slug($bar) !== '') {
            $links['/barreaux/' . self::slug($bar)] = ['/barreaux', mb_convert_case($bar, MB_CASE_TITLE)];
        }
        if ($citySlug !== '') {
            $links['/avocats/' . $citySlug] = ['/avocats/villes', mb_convert_case($city, MB_CASE_TITLE)];
        }
        foreach (explode('|', $row['specialties'] ?? '') as $specialty) {
            $specialty = trim(str_replace(["’", '  '], ["'", ' '], $specialty));
            $slug = self::slug(array_search($specialty, CnbDirectory::SPECIALTIES, true) ?: $specialty);
            if ($slug === '') {
                continue;
            }
            $links['/avocats/' . $slug] = ['/avocats/specialites', $specialty];
            if ($citySlug !== '') {
                $links["/avocats/$citySlug/$slug"] = ["/avocats/$citySlug", $specialty];
            }
        }
        return $links;
    }

    public static function page(string $path, int $page): string
    {
        return $page > 1 ? $path . '?page=' . $page : $path;
    }
}
