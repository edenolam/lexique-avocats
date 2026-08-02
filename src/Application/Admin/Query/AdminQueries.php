<?php

declare(strict_types=1);

namespace App\Application\Admin\Query;

use App\Application\Admin\Port\AdminReadRepository;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Domain\Identity\Role;
use InvalidArgumentException;

final readonly class AdminQueries
{
    public function __construct(private GetCurrentUser $currentUser, private AdminReadRepository $readModel)
    {
    }

    /** @return array<string, int> */
    public function dashboard(): array
    {
        $this->assertAdmin();
        return $this->readModel->dashboard();
    }
    public function users(int $page, int $perPage, ?string $role): PaginatedResult
    {
        $this->assertAdmin();
        self::pagination($page, $perPage);
        if ($role !== null && !in_array($role, ['client','lawyer','admin'], true)) {
            throw new InvalidArgumentException('Rôle invalide.');
        } return $this->readModel->users($page, $perPage, $role);
    }
    public function lawyers(int $page, int $perPage, ?string $status): PaginatedResult
    {
        $this->assertAdmin();
        self::pagination($page, $perPage);
        if ($status !== null && !in_array($status, ['draft','pending_approval','published','rejected'], true)) {
            throw new InvalidArgumentException('Statut de fiche invalide.');
        } return $this->readModel->lawyers($page, $perPage, $status);
    }
    public function appointments(int $page, int $perPage, ?string $status): PaginatedResult
    {
        $this->assertAdmin();
        self::pagination($page, $perPage);
        if ($status !== null && !in_array($status, ['confirmed','cancelled','completed','no_show'], true)) {
            throw new InvalidArgumentException('Statut de rendez-vous invalide.');
        } return $this->readModel->appointments($page, $perPage, $status);
    }
    public function payments(int $page, int $perPage, ?string $status): PaginatedResult
    {
        $this->assertAdmin();
        self::pagination($page, $perPage);
        if ($status !== null && !in_array($status, ['pending','succeeded','failed','refunded'], true)) {
            throw new InvalidArgumentException('Statut de paiement invalide.');
        } return $this->readModel->payments($page, $perPage, $status);
    }

    private function assertAdmin(): void
    {
        if ($this->currentUser->execute()?->role !== Role::Admin) {
            throw new AccessDenied('Un compte administrateur est requis.');
        }
    }
    private static function pagination(int $page, int $perPage): void
    {
        if ($page < 1 || $perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Pagination invalide.');
        }
    }
}
