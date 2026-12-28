<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\Lawyer\Search\LawyerSearchCriteria;

final class LawyerUrl
{
    public const ORIGIN = 'https://lexique-avocats.edenolam.com';

    public static function path(string $first, string $last, string $city, string $key): string
    {
        $slug = strtolower(str_replace(' ', '-', LawyerSearchCriteria::key("$first $last $city")));
        return '/avocats/' . ($slug ?: 'avocat') . '-' . $key;
    }
}
