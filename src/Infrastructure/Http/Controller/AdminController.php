<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Admin\Query\AdminQueries;
use App\Application\Admin\Query\PaginatedResult;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class AdminController
{
    public function __construct(private AdminQueries $queries)
    {
    }
    public function dashboard(Request $request): Response
    {
        return Response::json(['dashboard' => $this->queries->dashboard()]);
    }
    public function users(Request $r): Response
    {
        return $this->page($this->queries->users($this->int($r, 'page', 1), $this->int($r, 'per_page', 20), $this->string($r, 'role')));
    }
    public function lawyers(Request $r): Response
    {
        return $this->page($this->queries->lawyers($this->int($r, 'page', 1), $this->int($r, 'per_page', 20), $this->string($r, 'status')));
    }
    public function appointments(Request $r): Response
    {
        return $this->page($this->queries->appointments($this->int($r, 'page', 1), $this->int($r, 'per_page', 20), $this->string($r, 'status')));
    }
    public function payments(Request $r): Response
    {
        return $this->page($this->queries->payments($this->int($r, 'page', 1), $this->int($r, 'per_page', 20), $this->string($r, 'status')));
    }
    private function page(PaginatedResult $p): Response
    {
        return Response::json(['items' => $p->items,'pagination' => ['page' => $p->page,'per_page' => $p->perPage,'total' => $p->total,'pages' => (int)ceil($p->total / $p->perPage)]]);
    }
    private function string(Request $r, string $key): ?string
    {
        $v = $r->query[$key] ?? null;
        if ($v !== null && !is_string($v)) {
            throw new InvalidArgumentException('Filtre invalide.');
        }return $v;
    }
    private function int(Request $r, string $key, int $default): int
    {
        $v = $this->string($r, $key);
        if ($v === null) {
            return $default;
        }$i = filter_var($v, FILTER_VALIDATE_INT);
        if ($i === false) {
            throw new InvalidArgumentException('Pagination invalide.');
        }return $i;
    }
}
