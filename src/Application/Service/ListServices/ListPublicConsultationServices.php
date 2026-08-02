<?php

declare(strict_types=1);

namespace App\Application\Service\ListServices;

use App\Application\Lawyer\Profile\GetLawyerProfile;
use App\Application\Service\Port\ConsultationServiceRepository;
use App\Domain\Service\ConsultationService;

final readonly class ListPublicConsultationServices
{
    public function __construct(
        private GetLawyerProfile $getLawyerProfile,
        private ConsultationServiceRepository $services,
    ) {
    }

    /** @return list<ConsultationService> */
    public function execute(int $lawyerId): array
    {
        $profile = $this->getLawyerProfile->execute($lawyerId);

        return $this->services->findByLawyerId($profile->id ?? 0, true);
    }
}
