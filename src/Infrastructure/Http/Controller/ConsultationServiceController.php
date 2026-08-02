<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Service\ListServices\ListPublicConsultationServices;
use App\Application\Service\Manage\ManageConsultationServices;
use App\Domain\Service\ConsultationService;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class ConsultationServiceController
{
    public function __construct(
        private ManageConsultationServices $manageServices,
        private ListPublicConsultationServices $listPublicServices,
    ) {
    }

    public function create(Request $request): Response
    {
        return Response::json(['service' => $this->serialize($this->manageServices->create($request->parsedBody))], 201);
    }

    public function update(Request $request): Response
    {
        return Response::json(['service' => $this->serialize($this->manageServices->update($this->id($request), $request->parsedBody))]);
    }

    public function deactivate(Request $request): Response
    {
        return Response::json(['service' => $this->serialize($this->manageServices->deactivate($this->id($request)))]);
    }

    public function activate(Request $request): Response
    {
        return Response::json(['service' => $this->serialize($this->manageServices->activate($this->id($request)))]);
    }

    public function mine(Request $request): Response
    {
        return Response::json(['services' => array_map($this->serialize(...), $this->manageServices->mine())]);
    }

    public function publicList(Request $request): Response
    {
        return Response::json(['services' => array_map(
            $this->serialize(...),
            $this->listPublicServices->execute($this->id($request)),
        )]);
    }

    private function id(Request $request): int
    {
        $id = $request->routeParameters['id'] ?? '';
        if (!ctype_digit($id) || (int) $id <= 0) {
            throw new InvalidArgumentException('L’identifiant de la prestation ou de l’avocat est invalide.');
        }

        return (int) $id;
    }

    /** @return array<string, mixed> */
    private function serialize(ConsultationService $service): array
    {
        return [
            'id' => $service->id,
            'title' => $service->title,
            'description' => $service->description,
            'duration_minutes' => $service->durationMinutes,
            'price_cents' => $service->priceCents,
            'price' => number_format($service->priceCents / 100, 2, '.', ''),
            'currency' => 'EUR',
            'mode' => $service->mode->value,
            'active' => $service->active,
        ];
    }
}
