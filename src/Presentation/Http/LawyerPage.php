<?php

declare(strict_types=1);

namespace App\Presentation\Http;

final class LawyerPage
{
    /** @param array<string, mixed> $row */
    public static function render(array $row, string $url): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $city = $row['city'];
        $bar = $row['bar_name'];
        $place = $city ? ' à ' . $city : '';
        $specialties = array_filter(explode('|', $row['specialties'] ?? ''));
        $languages = array_filter(array_map('trim', explode(',', $row['languages'] ?? '')));
        $title = $escape("Me $name – Avocat$place | Lexique Avocats");
        $description = "Me $name, avocat$place, barreau de $bar. ";
        $description .= $specialties ? implode(', ', $specialties) . '.' : 'Adresse du cabinet et informations professionnelles.';
        $description = $escape(mb_strimwidth($description, 0, 170, '…'));
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $row['street'] ?? null,
            'postalCode' => $row['postal_code'],
            'addressLocality' => $city,
        ]);
        $person = array_filter([
            '@type' => 'Person',
            'name' => $name,
            'givenName' => $row['first_name'],
            'familyName' => $row['last_name'],
            'jobTitle' => 'Avocat',
            'url' => $url,
            'address' => $address,
            'memberOf' => ['@type' => 'Organization', 'name' => 'Barreau de ' . $bar],
            'knowsAbout' => array_values($specialties),
            'knowsLanguage' => array_values($languages),
        ]);
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => $url,
            'mainEntity' => $person,
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $url = $escape($url);
        $heading = $escape('Me ' . $name);
        $initials = $escape(mb_strtoupper(mb_substr($row['first_name'], 0, 1) . mb_substr($row['last_name'], 0, 1)));
        $subtitle = $escape("Avocat$place");
        $barName = $escape($bar);
        $street = $escape($row['street'] ?? '');
        $firm = '';
        if (!empty($row['siren'])) {
            $siren = $escape($row['siren']);
            $label = $escape($row['firm_name'] ?: 'Voir le cabinet');
            $firm = '<p><a class="button button-ghost" href="/cabinets/' . $siren . '">' . $label . ' →</a></p>';
            if (!empty($row['street_extra'])) {
                $street .= '<br>' . $escape($row['street_extra']);
            }
        }
        $town = $escape(trim($row['postal_code'] . ' ' . $city));
        $field = static function (string $label, ?string $value) use ($escape): string {
            return $value ? '<div><dt>' . $label . '</dt><dd>' . $escape($value) . '</dd></div>' : '';
        };
        $date = static fn (string $iso): string => implode('/', array_reverse(explode('-', $iso)));
        $fields = $field('Barreau', $bar)
            . $field('Prestation de serment', empty($row['oath_date']) ? null : $date($row['oath_date']))
            . $field('Spécialités déclarées', implode(' · ', $specialties))
            . $field('Langues déclarées', implode(', ', $languages))
            . $field('Consultations', implode(' · ', array_filter([
                !empty($row['accepts_video']) ? 'Visioconférence' : '',
                !empty($row['accepts_in_person']) ? 'En cabinet' : '',
            ])));
        $bio = empty($row['biography']) ? '' : '<p>' . nl2br($escape($row['biography'])) . '</p>';
        $map = '';
        if (isset($row['latitude'], $row['longitude'])) {
            $lat = (float) $row['latitude'];
            $lon = (float) $row['longitude'];
            $link = "https://www.openstreetmap.org/?mlat=$lat&amp;mlon=$lon#map=17/$lat/$lon";
            $map = '<a class="button button-primary" href="' . $link . '" rel="noreferrer">Voir le plan ↗</a>';
        }
        $source = 'Profil publié sur Lexique Avocats.';
        if (isset($row['snapshot'])) {
            $source = 'Source · <a href="https://www.data.gouv.fr/datasets/annuaire-des-avocats-de-france">'
                . 'Conseil national des barreaux</a> · Export du ' . $escape($date($row['snapshot']))
                . ' · Licence Ouverte 2.0. Les disponibilités ne figurent pas dans cet annuaire.';
        }

        $panel = isset($row['public_id']) ? ContactPanel::render($row['public_id'], $row['contacts'] ?? []) : '';
        $related = [];
        foreach (DirectoryLinks::categories($row) as $path => [$parent, $label]) {
            $text = match ($parent) {
                '/barreaux' => 'Barreau de ' . $label,
                '/avocats/villes' => 'Avocats à ' . $label,
                '/avocats/specialites' => $label,
                default => $label . ' à ' . $city,
            };
            $related[] = '<a href="' . $escape($path) . '">' . $escape($text) . '</a>';
        }
        $links = implode(' · ', $related);

        return <<<HTML
        <!doctype html>
        <html lang="fr">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>$title</title>
          <meta name="description" content="$description">
          <link rel="canonical" href="$url">
          <meta property="og:type" content="profile">
          <meta property="og:title" content="$title">
          <meta property="og:description" content="$description">
          <meta property="og:url" content="$url">
          <link rel="stylesheet" href="/assets/app.css">
          <link rel="stylesheet" href="/assets/profile.css">
          <script type="application/ld+json">$json</script>
        </head>
        <body>
          <header class="site-header">
            <a class="brand" href="/"><span class="brand-mark">L</span><span>Lexique <strong>Avocats</strong></span></a>
            <a class="button button-ghost" href="/#search">Rechercher</a>
          </header>
          <main>
            <nav aria-label="Fil d’Ariane"><a href="/">Annuaire des avocats</a> / $heading</nav>
            <article>
              <header>
                <span class="monogram" aria-hidden="true">$initials</span>
                <div><p class="eyebrow">Barreau de $barName</p><h1>$heading</h1><p>$subtitle</p></div>
              </header>
              <div class="columns">
                <section><h2>Parcours professionnel</h2>$bio<dl>$fields</dl></section>
                <aside><h2>Cabinet</h2>$firm<address>$street<br>$town</address>$map$panel</aside>
              </div>
            </article>
            <nav aria-label="Explorer l’annuaire"><a href="/avocats/france">Tous les avocats</a> · $links</nav>
            <p class="source">$source</p>
          </main>
          <footer><a href="/faq">FAQ</a> <a href="/cgv">Conditions et CGV</a> <a href="/confidentialite">Confidentialité et RGPD</a></footer>
        </body>
        </html>
        HTML;
    }
}
