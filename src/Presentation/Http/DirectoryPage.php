<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Infrastructure\Lawyer\Persistence\DirectoryCatalog;

final class DirectoryPage
{
    private static function link(string $path, string $label): string
    {
        return '<a href="' . htmlspecialchars($path) . '">' . htmlspecialchars($label) . '</a>';
    }

    private static function pagination(string $path, int $page, int $last): string
    {
        if ($last === 1) {
            return '';
        }
        $html = '<nav class="pagination" aria-label="Pagination">';
        $numbers = [1, $last];
        foreach ([1, 2, 10, 100] as $jump) {
            $numbers[] = $page - $jump;
            $numbers[] = $page + $jump;
        }
        $numbers[] = $page;
        sort($numbers);
        $previous = 0;
        foreach (array_unique($numbers) as $n) {
            if ($n < 1 || $n > $last) {
                continue;
            }
            if ($n > $previous + 1) {
                $html .= ' … ';
            }
            $html .= $n === $page ? "<strong aria-current=\"page\">$n</strong>"
                : self::link(DirectoryLinks::page($path, $n), (string) $n);
            $previous = $n;
        }
        return $html . '</nav>';
    }

    public static function render(DirectoryCatalog $catalog, string $path, int $page): string
    {
        $home = DirectoryLinks::HOME;
        $crumbs = self::link('/', 'Accueil');
        $title = 'Annuaire des avocats en France';
        $body = '';
        if ($path !== $home) {
            $crumbs .= ' / ' . self::link($home, 'Annuaire');
        }
        if ($path === $home) {
            foreach (DirectoryLinks::HUBS as $hub => $label) {
                $body .= '<h2>' . self::link($hub, $label . ' →') . '</h2><div class="groups">';
                $paths = array_keys($catalog->children[$hub] ?? []);
                usort($paths, fn ($a, $b) => $catalog->pages[$b]['amount'] <=> $catalog->pages[$a]['amount']);
                foreach (array_slice($paths, 0, 9) as $child) {
                    $body .= self::link($child, $catalog->pages[$child]['label']);
                }
                $body .= '</div>';
            }
        } elseif (isset(DirectoryLinks::HUBS[$path])) {
            $title = DirectoryLinks::HUBS[$path] . ' des avocats de France';
        } else {
            $entry = $catalog->pages[$path];
            $parent = $entry['parent'];
            $label = $entry['label'];
            if (isset(DirectoryLinks::HUBS[$parent])) {
                $crumbs .= ' / ' . self::link($parent, DirectoryLinks::HUBS[$parent]);
                $title = match ($parent) {
                    '/barreaux' => "Avocats du barreau de $label",
                    '/avocats/villes' => "Avocats à $label",
                    default => "Avocats en $label",
                };
            } else {
                $city = $catalog->pages[$parent]['label'];
                $crumbs .= ' / ' . self::link($parent, $city) . ' / ' . self::link('/avocats/' . basename($path), $label);
                $title = "Avocats à $city en $label";
            }
            $body = '<p>' . number_format($entry['amount'], 0, ',', ' ') . ' fiche'
                . ($entry['amount'] > 1 ? 's' : '') . '</p><ul class="members">';
            foreach ($catalog->members($path, $page) as $row) {
                $url = LawyerUrl::path($row['first_name'], $row['last_name'], $row['city'], $row['token']);
                $name = 'Me ' . $row['first_name'] . ' ' . $row['last_name'];
                $town = trim($row['postal_code'] . ' ' . $row['city']);
                $body .= '<li>' . self::link($url, $name) . '<small>'
                    . htmlspecialchars(($town ? "$town · " : '') . 'Barreau de ' . $row['bar_name']) . '</small></li>';
            }
            $body .= '</ul>';
        }
        $last = $catalog->countPages($path);
        if (!isset(DirectoryLinks::HUBS[$path])) {
            $body .= self::pagination($path, $page, $last);
        }
        $links = $catalog->links($path, $page);
        if ($links) {
            if (!isset(DirectoryLinks::HUBS[$path])) {
                $body .= $catalog->pages[$path]['parent'] === '/avocats/villes'
                    ? '<h2>Spécialités dans cette ville</h2>' : '<h2>Villes pour cette spécialité</h2>';
            }
            $body .= '<div class="groups">';
            foreach ($links as $child => $label) {
                $body .= self::link($child, $label . ' (' . $catalog->pages[$child]['amount'] . ')');
            }
            $body .= '</div>';
            if (isset(DirectoryLinks::HUBS[$path])) {
                $body .= self::pagination($path, $page, $last);
            }
        }
        $heading = htmlspecialchars($title . ($page > 1 ? " – Page $page" : ''));
        $canonical = LawyerUrl::ORIGIN . DirectoryLinks::page($path, $page);
        return <<<HTML
        <!doctype html>
        <html lang="fr"><head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>$heading | Lexique Avocats</title>
          <meta name="description" content="$heading. Consultez les fiches professionnelles et les coordonnées des cabinets.">
          <link rel="canonical" href="$canonical">
          <link rel="stylesheet" href="/assets/app.css">
          <link rel="stylesheet" href="/assets/browse.css">
        </head><body>
          <header class="site-header">
            <a class="brand" href="/"><span class="brand-mark">L</span><span>Lexique <strong>Avocats</strong></span></a>
            <a class="button button-ghost" href="/#search">Rechercher</a>
          </header>
          <main>
            <nav aria-label="Fil d’Ariane">$crumbs</nav>
            <h1>$heading</h1>
            $body
          </main>
        </body></html>
        HTML;
    }
}
