<?php

declare(strict_types=1);

namespace App\Application\Lawyer;

use App\Application\Lawyer\Search\LawyerSearchCriteria;

final class FirmOffices
{
    /** @param array<string,mixed> $member */
    private static function addressKey(array $member): ?string
    {
        $street = LawyerSearchCriteria::key($member['street'] ?? '');
        $city = $member['city_key'];
        $postal = trim($member['postal_code']);
        if ($street === '' || $city === '' || !preg_match('/^[0-9]{5}$/D', $postal)) {
            return null;
        }
        $extra = LawyerSearchCriteria::key($member['street_extra'] ?? '');
        return "address:$postal:$city:$street:$extra";
    }

    /**
     * @param list<array<string,mixed>> $members Members of one SIREN.
     * @return array<string,list<array<string,mixed>>>
     */
    public static function group(array $members): array
    {
        $sites = [];
        foreach ($members as $member) {
            $address = self::addressKey($member);
            if ($address !== null && !empty($member['siret'])) {
                $sites[$address]['siret:' . $member['siret']] = true;
            }
        }
        $groups = [];
        foreach ($members as $member) {
            $address = self::addressKey($member);
            $matches = $sites[$address ?? ''] ?? [];
            // A shared address cannot disambiguate two known establishments.
            $key = match (true) {
                !empty($member['siret']) => 'siret:' . $member['siret'],
                $address === null, count($matches) > 1 => 'unknown',
                count($matches) === 1 => array_key_first($matches),
                default => $address,
            };
            $groups[$key][] = $member;
        }
        return $groups;
    }
}
