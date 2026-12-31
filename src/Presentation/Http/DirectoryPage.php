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
        return self::layout($heading, $canonical, $crumbs, $body);
    }

    /**
     * @param list<array<string,mixed>> $members
     * @param array<string,list<array<string,mixed>>> $groups
     * @param array<string,array<string,string>> $contacts
     */
    public static function firm(string $siren, array $members, array $groups, array $contacts): string
    {
        $names = array_unique(array_filter(array_column($members, 'firm_name')));
        $heading = count($names) === 1 ? htmlspecialchars(reset($names)) : "Cabinet · SIREN $siren";
        $crumbs = self::link('/', 'Accueil') . ' / ' . self::link(DirectoryLinks::HOME, 'Annuaire') . ' / Cabinet';
        $body = '<p class="eyebrow">SIREN ' . $siren . ' · ' . count($members)
            . (count($members) > 1 ? ' avocats' : ' avocat') . '</p>';
        $body .= '<p>Les avocats sont regroupés par établissement lorsque le SIRET est connu, '
            . 'sinon par adresse d’exercice déclarée.</p>';
        $sections = '';
        $navigation = '';
        $number = 0;
        foreach ($groups as $key => $rows) {
            $site = str_starts_with($key, 'siret:');
            $first = $rows[0];
            $links = '';
            foreach ($rows as $row) {
                $town = trim($row['postal_code'] . ' ' . $row['city']);
                $address = implode(', ', array_filter([$row['street'], $row['street_extra'] ?? '', $town]));

                $url = LawyerUrl::path($row['first_name'], $row['last_name'], $row['city'], 'c' . $row['public_id']);
                $name = 'Me ' . $row['first_name'] . ' ' . $row['last_name'];
                $details = ['Barreau de ' . $row['bar_name']];
                if (count($names) > 1 && $row['firm_name']) {
                    $details[] = $row['firm_name'];
                }
                if ($site || $key === 'unknown') {
                    $details[] = $address;
                }
                $links .= '<li>' . self::link($url, $name) . '<small>'
                    . htmlspecialchars(implode(' · ', array_filter($details))) . '</small></li>';
            }
            $label = match (true) {
                $site => 'Établissement · SIRET ' . substr($key, 6),
                $key === 'unknown' => 'Établissement à préciser',
                default => implode(', ', array_filter([$first['street'], $first['street_extra'] ?? '',
                    trim($first['postal_code'] . ' ' . $first['city'])])),
            };
            $id = 'lieu-' . ++$number;
            $navigation .= self::link('#' . $id, $label . ' (' . count($rows) . ')');
            $contact = isset($contacts[$key]) ? '<nav aria-label="Coordonnées du cabinet">'
                . ContactPanel::links($contacts[$key])
                . '<p><a href="mailto:contact@edenolam.com?subject=Rectification%20cabinet%20' . $siren
                . '">Rectifier ou retirer les coordonnées</a></p>'
                . '<details><summary>Vos droits</summary><p>Nous rapprochons les données publiques du CNB et '
                . 'd’OpenStreetMap pour faciliter le contact avec ce cabinet. Les coordonnées sont vérifiées par un '
                . 'administrateur avant publication, pour 180 jours maximum. Pour demander un accès, une correction '
                . 'ou un retrait sans compte, écrivez à contact@edenolam.com en indiquant le lieu concerné.</p></details></nav>' : '';
            $sections .= '<section id="' . $id . '"><h2>' . htmlspecialchars($label)
                . '</h2>' . $contact . '<ul class="members">' . $links . '</ul></section>';
        }
        if ($number > 1) {
            $body .= '<nav class="groups" aria-label="Lieux d’exercice">' . $navigation . '</nav>';
        }
        $body .= $sections;
        $body .= '<p>Source · ' . self::link('https://www.data.gouv.fr/datasets/annuaire-des-avocats-de-france', 'CNB')
            . ' · Export du ' . htmlspecialchars($members[0]['snapshot']) . ' · Licence Ouverte 2.0</p>';
        return self::layout($heading, LawyerUrl::ORIGIN . '/cabinets/' . $siren, $crumbs, $body);
    }

    private static function layout(string $heading, string $canonical, string $crumbs, string $body): string
    {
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
          <footer><a href="/faq">FAQ</a> <a href="/cgv">Conditions et CGV</a> <a href="/confidentialite">Confidentialité et RGPD</a></footer>
        </body></html>
        HTML;
    }
}
