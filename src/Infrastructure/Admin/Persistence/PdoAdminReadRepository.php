<?php

declare(strict_types=1);

namespace App\Infrastructure\Admin\Persistence;

use App\Application\Admin\Port\AdminReadRepository;
use App\Application\Admin\Query\PaginatedResult;
use PDO;

final readonly class PdoAdminReadRepository implements AdminReadRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function dashboard(): array
    {
        return [
            'users_total' => $this->count('users'),
            'clients_total' => $this->count('users', "role = 'client'"),
            'lawyers_total' => $this->count('users', "role = 'lawyer'"),
            'profiles_pending' => $this->count('lawyers', "status = 'pending_approval'"),
            'profiles_published' => $this->count('lawyers', "status = 'published'"),
            'appointments_upcoming' => $this->count('appointments', "status = 'confirmed' AND start_at > CURRENT_TIMESTAMP"),
            'payments_pending' => $this->count('payments', "status = 'pending'"),
            'revenue_cents' => (int) $this->db->query("SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE status = 'succeeded'")->fetchColumn(),
        ];
    }

    public function users(int $page, int $perPage, ?string $role): PaginatedResult
    {
        return $this->paginate('users u', 'u.id, u.email, u.role, u.created_at', $role === null ? '' : 'u.role = :filter', ['filter' => $role], 'u.created_at DESC, u.id DESC', $page, $perPage);
    }

    public function lawyers(int $page, int $perPage, ?string $status): PaginatedResult
    {
        return $this->paginate('lawyers l JOIN users u ON u.id = l.user_id', 'l.id, u.email, l.first_name, l.last_name, l.bar_name, l.registration_number, l.city, l.status, l.created_at', $status === null ? '' : 'l.status = :filter', ['filter' => $status], 'l.created_at DESC, l.id DESC', $page, $perPage);
    }

    public function appointments(int $page, int $perPage, ?string $status): PaginatedResult
    {
        return $this->paginate('appointments a JOIN users c ON c.id = a.client_user_id JOIN lawyers l ON l.id = a.lawyer_id', 'a.id, c.email AS client_email, l.first_name AS lawyer_first_name, l.last_name AS lawyer_last_name, a.mode, a.start_at, a.end_at, a.price_cents, a.status, a.created_at', $status === null ? '' : 'a.status = :filter', ['filter' => $status], 'a.start_at DESC, a.id DESC', $page, $perPage);
    }

    public function payments(int $page, int $perPage, ?string $status): PaginatedResult
    {
        return $this->paginate('payments p JOIN appointments a ON a.id = p.appointment_id JOIN users c ON c.id = a.client_user_id', 'p.id, p.appointment_id, c.email AS client_email, p.provider, p.amount_cents, p.currency, p.status, p.created_at', $status === null ? '' : 'p.status = :filter', ['filter' => $status], 'p.created_at DESC, p.id DESC', $page, $perPage);
    }

    /** @param array<string, string|null> $parameters */
    private function paginate(string $from, string $select, string $where, array $parameters, string $order, int $page, int $perPage): PaginatedResult
    {
        $condition = $where === '' ? '' : ' WHERE ' . $where;
        $count = $this->db->prepare('SELECT COUNT(*) FROM ' . $from . $condition);
        $count->execute(array_filter($parameters, static fn ($value): bool => $value !== null));
        $query = $this->db->prepare('SELECT ' . $select . ' FROM ' . $from . $condition . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset');
        foreach ($parameters as $name => $value) {
            if ($value !== null) {
                $query->bindValue(':' . $name, $value);
            }
        }
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $query->execute();

        return new PaginatedResult($query->fetchAll(), (int) $count->fetchColumn(), $page, $perPage);
    }

    private function count(string $table, string $where = ''): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM ' . $table . ($where === '' ? '' : ' WHERE ' . $where))->fetchColumn();
    }
}
