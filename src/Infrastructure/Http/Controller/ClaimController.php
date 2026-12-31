<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Domain\Identity\Role;
use App\Infrastructure\Lawyer\Persistence\FirmContacts;
use App\Infrastructure\Lawyer\Persistence\ProfessionalContacts;
use App\Presentation\Http\LawyerUrl;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use PDO;

final readonly class ClaimController
{
    public function __construct(private PDO $app, private string $directory, private GetCurrentUser $current)
    {
    }

    public function manage(Request $request): Response
    {
        $user = $this->current->execute();
        if ($user?->role !== Role::Lawyer) {
            return Response::json(['error' => 'Connectez-vous avec un compte avocat.'], 403);
        }
        $id = $request->routeParameters['id'];
        if (!$this->profile($id)) {
            return Response::json(['error' => 'Fiche introuvable.'], 404);
        }
        $args = [$id, $user->id];
        $db = $this->app;
        if ($request->method === 'POST') {
            $stmt = $db->prepare("INSERT OR IGNORE INTO directory_claims(profile,user_id,verification_code)
                SELECT ?,?,hex(randomblob(8)) WHERE NOT EXISTS (SELECT 1 FROM directory_claims WHERE profile=? AND status='approved')
                AND (SELECT count(*) FROM directory_claims WHERE user_id=? AND created_at>=datetime('now','-1 day'))<3");
            $stmt->execute([...$args, ...$args]);
            if (!$stmt->rowCount()) {
                return Response::json(['error' => 'Fiche déjà revendiquée, demande en cours ou limite quotidienne atteinte.'], 409);
            }
        }
        if ($request->method === 'PUT') {
            foreach (['phone', 'email', 'website'] as $field) {
                if (!isset($request->parsedBody[$field])) {
                    return Response::json(['error' => 'Formulaire incomplet.'], 422);
                }
            }
            $data = ProfessionalContacts::clean($request->parsedBody);
            $stmt = $db->prepare("UPDATE directory_claims SET phone=?,email=?,website=?,edited_at=CURRENT_TIMESTAMP
                WHERE profile=? AND user_id=? AND status='approved'");
            $stmt->execute([...array_values($data), ...$args]);
            if (!$stmt->rowCount()) {
                return Response::json(['error' => 'Validation de la demande requise.'], 403);
            }
        }
        $stmt = $db->prepare('SELECT id,status,verification_code FROM directory_claims WHERE profile=? AND user_id=? ORDER BY id DESC LIMIT 1');
        $stmt->execute($args);
        $claim = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['status' => 'available'];
        $hidden = $db->prepare('SELECT 1 FROM hidden_directory_contacts WHERE profile=?');
        $hidden->execute([$id]);
        return Response::json($claim + ['hidden' => (bool) $hidden->fetchColumn()]);
    }

    /** @return array<string,string>|false */
    private function profile(string $id): array|false
    {
        if (!is_file($this->directory) || !preg_match('/^[0-9a-f]{16}$/D', $id)) {
            return false;
        }
        $stmt = (new PDO('sqlite:' . $this->directory))->prepare(
            'SELECT first_name,last_name,city,bar_name FROM directory WHERE public_id=?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function report(Request $request): Response
    {
        $profile = $request->routeParameters['id'];
        if (!$this->profile($profile)) {
            return Response::json(['error' => 'Fiche introuvable.'], 404);
        }
        $stmt = $this->app->prepare('INSERT OR IGNORE INTO directory_contact_reports(profile) VALUES(?)');
        $stmt->execute([$profile]);
        return Response::json(['reported' => true]);
    }

    public function firmContacts(Request $request): Response
    {
        $admin = $this->current->execute();
        if ($admin?->role !== Role::Admin || !$admin->id) {
            return Response::json(['error' => 'Administration uniquement.'], 403);
        }
        $contacts = new FirmContacts($this->app, $this->directory);
        $items = $contacts->proposals();
        if ($request->method === 'GET') {
            return Response::json(['proposals' => array_values($items)]);
        }
        $item = $items[$request->routeParameters['id']] ?? null;
        if (!$item) {
            return Response::json(['error' => 'Proposition expirée ou modifiée.'], 409);
        }
        $action = $request->parsedBody['action'] ?? null;
        if (!in_array($action, ['approved', 'rejected', 'blocked', 'restore'], true)) {
            return Response::json(['error' => 'Décision inconnue.'], 422);
        }
        if ($action === 'approved' && ($request->parsedBody['verified'] ?? false) !== true) {
            return Response::json(['error' => 'Vérifiez le cabinet, les coordonnées et le droit de diffusion.'], 422);
        }
        return $contacts->decide($item, $action, $admin->id)
            ? Response::json(['updated' => true])
            : Response::json(['error' => 'Décision incompatible avec le blocage.'], 409);
    }

    public function review(Request $request): Response
    {
        $admin = $this->current->execute();
        if ($admin?->role !== Role::Admin) {
            return Response::json(['error' => 'Administration uniquement.'], 403);
        }
        if ($request->method === 'GET') {
            $rows = $this->app->query("SELECT c.id,c.profile,c.status,c.created_at,u.email FROM directory_claims c
                JOIN users u ON u.id=c.user_id WHERE c.status IN ('pending','approved')
                ORDER BY c.status DESC,c.id");
            $claims = [];
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $p = $this->profile($row['profile']);
                $row['path'] = $p ? LawyerUrl::path($p['first_name'], $p['last_name'], $p['city'], 'c' . $row['profile']) : null;
                $claims[] = $row;
            }
            $reports = $this->app->query('SELECT profile,reported_at FROM directory_contact_reports ORDER BY reported_at')
                ->fetchAll(PDO::FETCH_ASSOC);
            $hidden = $this->app->query('SELECT profile FROM hidden_directory_contacts')->fetchAll(PDO::FETCH_COLUMN);
            return Response::json(['claims' => $claims, 'reports' => $reports, 'hidden' => $hidden]);
        }
        $action = $request->parsedBody['action'] ?? '';
        $profile = $request->routeParameters['id'];
        if ($action === 'hide' || $action === 'restore') {
            if (!$this->profile($profile)) {
                return Response::json(['error' => 'Fiche introuvable.'], 404);
            }
            $hide = $action === 'hide';
            $stmt = $this->app->prepare($hide ? 'INSERT OR IGNORE INTO hidden_directory_contacts VALUES(?,?)'
                : 'DELETE FROM hidden_directory_contacts WHERE profile=?');
            $stmt->execute($hide ? [$profile, $admin->id] : [$profile]);
            $this->app->prepare('DELETE FROM directory_contact_reports WHERE profile=?')->execute([$profile]);
            return Response::json(['hidden' => $hide]);
        }
        $id = $request->parsedBody['claim'] ?? null;
        if (!is_int($id) || !in_array($action, ['approved', 'rejected', 'revoked'], true)) {
            return Response::json(['error' => 'Décision inconnue.'], 422);
        }
        if ($action === 'approved' && (!$this->profile($profile) || ($request->parsedBody['verified'] ?? false) !== true)) {
            return Response::json(['error' => 'Vérifiez l’identité et le compte par un canal indépendant.'], 422);
        }
        $stmt = $this->app->prepare("UPDATE OR IGNORE directory_claims SET status=?,reviewed_by=?,
            reviewed_at=CURRENT_TIMESTAMP,verification_code=NULL,phone=NULL,email=NULL,website=NULL
            WHERE id=? AND profile=? AND status=? AND (? != 'approved' OR verification_code=?)");
        $code = $request->parsedBody['code'] ?? '';
        $stmt->execute([$action, $admin->id, $id, $profile, $action === 'revoked' ? 'approved' : 'pending',
            $action, is_string($code) ? strtoupper(trim($code)) : '']);
        return $stmt->rowCount() ? Response::json(['status' => $action])
            : Response::json(['error' => 'Décision incompatible ou fiche déjà attribuée.'], 409);
    }
}
