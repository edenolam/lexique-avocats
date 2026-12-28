<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Lawyer\Profile\GetLawyerProfile;
use App\Application\Lawyer\Profile\ListSpecialties;
use App\Application\Lawyer\Profile\SaveLawyerProfile;
use App\Application\Lawyer\Review\ReviewLawyerProfile;
use App\Application\Lawyer\Review\SubmitLawyerProfile;
use App\Application\Lawyer\Search\LawyerSearchCriteria;
use App\Application\Lawyer\Search\SearchLawyers;
use App\Domain\Lawyer\LawyerProfile;
use App\Domain\Lawyer\ProfileStatus;
use App\Presentation\Http\LawyerUrl;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class LawyerProfileController
{
    public function __construct(
        private SaveLawyerProfile $saveProfile,
        private GetLawyerProfile $getProfile,
        private ListSpecialties $listSpecialties,
        private SubmitLawyerProfile $submitProfile,
        private ReviewLawyerProfile $reviewProfile,
        private SearchLawyers $searchLawyers,
    ) {
    }

    public function save(Request $request): Response
    {
        return Response::json(['lawyer' => $this->serialize($this->saveProfile->execute($request->parsedBody))]);
    }

    public function show(Request $request): Response
    {
        $rawId = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            throw new InvalidArgumentException('L’identifiant de l’avocat est invalide.');
        }

        return Response::json(['lawyer' => $this->serialize($this->getProfile->execute((int) $rawId))]);
    }

    public function specialties(Request $request): Response
    {
        return Response::json(['specialties' => $this->listSpecialties->execute()]);
    }

    public function submit(Request $request): Response
    {
        return Response::json(['lawyer' => $this->serialize($this->submitProfile->execute())]);
    }

    public function approve(Request $request): Response
    {
        return Response::json(['lawyer' => $this->serialize($this->reviewProfile->approve($this->routeId($request)))]);
    }

    public function reject(Request $request): Response
    {
        $reason = $request->parsedBody['reason'] ?? null;
        if (!is_string($reason)) {
            throw new InvalidArgumentException('Le motif du rejet est obligatoire.');
        }

        return Response::json(['lawyer' => $this->serialize($this->reviewProfile->reject($this->routeId($request), $reason))]);
    }

    public function search(Request $request): Response
    {
        $criteria = new LawyerSearchCriteria(
            officeLat: $this->queryFloat($request, 'office_lat'),
            officeLon: $this->queryFloat($request, 'office_lon'),
            name: $this->queryString($request, 'name'),
            city: $this->queryString($request, 'city'),
            specialtyId: $this->queryInt($request, 'specialty_id'),
            latitude: $this->queryFloat($request, 'latitude'),
            longitude: $this->queryFloat($request, 'longitude'),
            radiusKm: $this->queryFloat($request, 'radius_km'),
            page: $this->queryInt($request, 'page') ?? 1,
            perPage: $this->queryInt($request, 'per_page') ?? 20,
        );
        if ($this->queryString($request, 'view') === 'map') {
            return Response::json($this->searchLawyers->map($criteria));
        }
        $results = array_map(fn ($result): array => is_array($result) ? $result : [
            ...$this->serialize($result->profile),
            'distance_km' => $result->distanceKm,
        ], $this->searchLawyers->execute($criteria));

        return Response::json(['lawyers' => $results, 'page' => $criteria->page, 'per_page' => $criteria->perPage]);
    }

    /** @return array<string, mixed> */
    private function serialize(LawyerProfile $profile): array
    {
        return [
            'id' => $profile->id,
            'profile_url' => $profile->status === ProfileStatus::Published ? LawyerUrl::path(
                $profile->firstName,
                $profile->lastName,
                $profile->city,
                'p' . $profile->id
            ) : null,
            'first_name' => $profile->firstName,
            'last_name' => $profile->lastName,
            'bar_name' => $profile->barName,
            'registration_number' => $profile->registrationNumber,
            'biography' => $profile->biography,
            'address' => [
                'line' => $profile->addressLine,
                'postal_code' => $profile->postalCode,
                'city' => $profile->city,
                'latitude' => $profile->latitude,
                'longitude' => $profile->longitude,
            ],
            'consultation_modes' => [
                'video' => $profile->acceptsVideo,
                'in_person' => $profile->acceptsInPerson,
            ],
            'specialty_ids' => $profile->specialtyIds,
            'status' => $profile->status->value,
            'rejection_reason' => $profile->rejectionReason,
        ];
    }

    private function routeId(Request $request): int
    {
        $rawId = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            throw new InvalidArgumentException('L’identifiant de l’avocat est invalide.');
        }
        return (int) $rawId;
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException(sprintf('Le paramètre « %s » est invalide.', $key));
        }
        return $value;
    }

    private function queryInt(Request $request, string $key): ?int
    {
        $value = $this->queryString($request, $key);
        if ($value === null) {
            return null;
        }
        $validated = filter_var($value, FILTER_VALIDATE_INT);
        if ($validated === false) {
            throw new InvalidArgumentException(sprintf('Le paramètre « %s » doit être entier.', $key));
        }
        return $validated;
    }

    private function queryFloat(Request $request, string $key): ?float
    {
        $value = $this->queryString($request, $key);
        if ($value === null) {
            return null;
        }
        $validated = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($validated === false) {
            throw new InvalidArgumentException(sprintf('Le paramètre « %s » doit être numérique.', $key));
        }
        return $validated;
    }
}
