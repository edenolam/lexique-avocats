<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Lawyer\FirmOffices;
use App\Infrastructure\Lawyer\Persistence\DirectoryCatalog;
use App\Infrastructure\Lawyer\Persistence\FirmContacts;
use App\Infrastructure\Lawyer\Persistence\ProfessionalContacts;
use App\Presentation\Http\DirectoryLinks;
use App\Presentation\Http\DirectoryPage;
use App\Presentation\Http\LawyerPage;
use App\Presentation\Http\LawyerUrl;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use PDO;

final class PublicDirectoryController
{
    private const SIZE = 5000;

    public function __construct(private readonly PDO $app, private readonly string $directory)
    {
    }

    private function cnb(): ?PDO
    {
        if (!is_file($this->directory)) {
            return null;
        }
        $db = new PDO('sqlite:' . $this->directory);
        $db->exec('PRAGMA query_only = ON');
        return $db;
    }

    public function show(Request $request): Response
    {
        $slug = $request->routeParameters['slug'];
        if (preg_match('/^sitemap-(cnb|local)-([1-9][0-9]{0,5})\.xml$/D', $slug, $parts)) {
            return $this->sitemap($parts[1], (int) $parts[2]);
        }
        if (!preg_match('/^[a-z0-9-]+-(c[0-9a-f]{16}|p[1-9][0-9]{0,17})$/D', $slug, $parts)) {
            return $this->browse($request);
        }
        $key = $parts[1];
        $id = substr($key, 1);
        if ($key[0] === 'c') {
            $stmt = $this->cnb()?->prepare('SELECT * FROM directory WHERE public_id = ?');
        } else {
            $stmt = $this->app->prepare("SELECT first_name, last_name, bar_name, city, postal_code,
                address_line AS street, biography, latitude, longitude, accepts_video, accepts_in_person,
                (SELECT group_concat(s.name, '|') FROM specialties s JOIN lawyer_specialties ls
                ON s.id = ls.specialty_id WHERE ls.lawyer_id = lawyers.id) AS specialties
                FROM lawyers WHERE id = ? AND status = 'published'");
        }
        $stmt?->execute([$id]);
        $row = $stmt?->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return self::missing();
        }
        $path = LawyerUrl::path($row['first_name'], $row['last_name'], $row['city'], $key);
        if ($request->path !== $path) {
            return new Response('', 301, ['Location' => $path]);
        }
        if ($key[0] === 'c') {
            $contacts = new ProfessionalContacts($this->app, dirname($this->directory) . '/contacts.sqlite');
            $row['contacts'] = $contacts->get($row);
        }
        return Response::html(LawyerPage::render($row, LawyerUrl::ORIGIN . $path));
    }

    public function firm(Request $request): Response
    {
        $siren = $request->routeParameters['siren'];
        if (!preg_match('/^[0-9]{9}$/D', $siren)) {
            return self::missing();
        }
        $db = $this->cnb();
        if (!$db || !$db->query("SELECT 1 FROM pragma_table_info('directory') WHERE name='siren'")->fetchColumn()) {
            return self::missing();
        }
        $statement = $db->prepare('SELECT * FROM directory WHERE siren = ?
            ORDER BY city_key, postal_code, street, last_name, first_name, public_id');
        $statement->execute([$siren]);
        $members = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!$members) {
            return self::missing();
        }
        $groups = FirmOffices::group($members);
        $contacts = new FirmContacts($this->app, $this->directory);
        return Response::html(DirectoryPage::firm($siren, $members, $groups, $contacts->published($siren, $groups)));
    }

    private ?DirectoryCatalog $catalog = null;

    private function catalog(): DirectoryCatalog
    {
        return $this->catalog ??= new DirectoryCatalog($this->app, $this->cnb());
    }

    public function browse(Request $request): Response
    {
        $path = rtrim($request->path, '/');
        $page = $request->query['page'] ?? '1';
        if (
            !is_string($page) || !preg_match('/^[1-9][0-9]{0,5}$/D', $page)
            || (int) $page > $this->catalog()->countPages($path)
        ) {
            return self::missing();
        }
        if ($request->path !== $path || ($page === '1' && isset($request->query['page']))) {
            return new Response('', 301, ['Location' => DirectoryLinks::page($path, (int) $page)]);
        }
        return Response::html(DirectoryPage::render($this->catalog(), $path, (int) $page));
    }

    private static function missing(): Response
    {
        return Response::html('<!doctype html><html lang="fr"><meta charset="utf-8"><title>Fiche introuvable</title>'
            . '<meta name="robots" content="noindex"><h1>Fiche introuvable</h1><a href="/">Consulter l’annuaire</a></html>', 404);
    }

    public function robots(Request $request): Response
    {
        return new Response("User-agent: *\nAllow: /\nSitemap: " . LawyerUrl::ORIGIN . "/sitemap.xml\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    public function index(Request $request): Response
    {
        $counts = [
            'cnb' => (int) $this->cnb()?->query('SELECT COUNT(*) FROM directory')->fetchColumn(),
            'local' => (int) $this->app->query("SELECT COUNT(*) FROM lawyers WHERE status = 'published'")->fetchColumn(),
        ];
        $body = '<sitemap><loc>' . LawyerUrl::ORIGIN . '/sitemap-pages.xml</loc></sitemap>';
        foreach ($counts as $source => $count) {
            for ($n = 1; $n <= ceil($count / self::SIZE); ++$n) {
                $body .= '<sitemap><loc>' . LawyerUrl::ORIGIN . "/avocats/sitemap-$source-$n.xml</loc></sitemap>";
            }
        }
        return self::xml('sitemapindex', $body);
    }

    public function pages(Request $request): Response
    {
        $body = '<url><loc>' . LawyerUrl::ORIGIN . '/</loc></url>';
        foreach ($this->catalog()->urls() as $url) {
            $body .= '<url><loc>' . LawyerUrl::ORIGIN . htmlspecialchars($url, ENT_XML1) . '</loc></url>';
        }
        return self::xml('urlset', $body);
    }

    private function sitemap(string $source, int $page): Response
    {
        $cnb = $source === 'cnb';
        $db = $cnb ? $this->cnb() : $this->app;
        $query = $cnb
            ? "SELECT first_name,last_name,city,'c'||public_id AS token FROM directory ORDER BY public_id"
            : "SELECT first_name,last_name,city,'p'||id AS token FROM lawyers WHERE status='published' ORDER BY id";
        $rows = $db?->query($query . ' LIMIT ' . self::SIZE . ' OFFSET ' . (($page - 1) * self::SIZE));
        $body = '';
        while ($row = $rows?->fetch(PDO::FETCH_ASSOC)) {
            $path = LawyerUrl::path($row['first_name'], $row['last_name'], $row['city'], $row['token']);
            $body .= '<url><loc>' . LawyerUrl::ORIGIN . $path . '</loc></url>';
        }
        return $body === '' ? self::missing() : self::xml('urlset', $body);
    }

    private static function xml(string $root, string $body): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . "<$root xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">$body</$root>";
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }
}
