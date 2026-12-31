<?php

declare(strict_types=1);

namespace App\Presentation\Http;

final class ContactPanel
{
    /** @param array<string,string> $data */
    public static function links(array $data): string
    {
        $phone = htmlspecialchars($data['phone'] ?? '');
        $email = htmlspecialchars($data['email'] ?? '');
        $website = htmlspecialchars($data['website'] ?? '');
        $links = '';
        if ($phone) {
            $links .= "<p><a href=\"tel:$phone\">Appeler le cabinet · $phone</a></p>";
        }
        if ($email) {
            $mailto = htmlspecialchars(str_replace("%40", "@", rawurlencode($data['email'])));
            $links .= "<p><a href=\"mailto:$mailto\">$email</a></p>";
        }
        if ($website) {
            $host = htmlspecialchars((string) parse_url($data['website'], PHP_URL_HOST));
            $links .= "<p><a href=\"$website\" rel=\"nofollow noreferrer\">Site du cabinet · $host ↗</a></p>";
        }
        if ($links) {
            $source = isset($data['source'])
                ? '<a href="' . htmlspecialchars($data['source']) . '">Rapprochement automatique</a> · '
                . '<a href="https://www.openstreetmap.org/copyright/fr">© contributeurs OpenStreetMap (ODbL)</a>'
                : 'Coordonnées renseignées par l’avocat';
            $links .= '<small>' . $source . ' · ' . htmlspecialchars($data['checked']) . '</small>';
        }
        return $links;
    }

    /** @param array<string,string> $data */
    public static function render(string $id, array $data): string
    {
        $phone = htmlspecialchars($data['phone'] ?? '');
        $email = htmlspecialchars($data['email'] ?? '');
        $website = htmlspecialchars($data['website'] ?? '');
        $links = self::links($data);
        if ($links) {
            $links .= '<p><button id="report-contact" type="button" class="button button-ghost">'
                . 'Signaler ou demander le retrait des coordonnées</button></p><p id="report-result" role="status"></p>';
        }
        $token = htmlspecialchars($id);
        return <<<HTML
        <div class="contact-panel" data-profile="$token">
          $links
          <details>
            <summary>Vous êtes cet avocat ? Revendiquer ou gérer ma fiche</summary>
            <p>Un administrateur vérifie votre identité auprès du cabinet avant toute modification.</p>
            <form id="claim-auth" hidden>
              <label>E-mail professionnel<input required type="email" name="email" autocomplete="username"></label>
              <label>Mot de passe<input required type="password" name="password" autocomplete="current-password"></label>
              <button class="button button-primary">Se connecter</button>
              <small>Nouveau compte · 12 caractères minimum, majuscule, minuscule et chiffre.</small>
              <button class="button button-ghost" value="register">Créer un compte avocat</button>
            </form>
            <p id="claim-status" role="status"></p>
            <button type="button" class="button button-primary" id="claim-send" hidden>Revendiquer cette fiche</button>
            <form id="claim-edit" hidden>
              <p>Ces coordonnées seront publiques. Videz un champ pour le masquer, même après actualisation.</p>
              <label>Téléphone<input type="tel" name="phone" value="$phone"></label>
              <label>E-mail<input type="email" name="email" value="$email"></label>
              <label>Site internet<input type="url" name="website" value="$website" placeholder="https://…"></label>
              <button class="button button-primary">Enregistrer</button>
            </form>
            <button id="claim-out" type="button" class="button button-ghost" hidden>Se déconnecter</button>
            <noscript>Activez JavaScript pour gérer cette fiche.</noscript>
          </details>
        </div>
        <script src="/assets/claims.js" defer></script>
        HTML;
    }
}
