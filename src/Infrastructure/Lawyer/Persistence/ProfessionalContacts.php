<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use InvalidArgumentException;
use PDO;

final readonly class ProfessionalContacts
{
    public function __construct(private PDO $app, private string $file)
    {
    }

    /** @param array<string,mixed> $values
     * @return array{phone:string,email:string,website:string}
     */
    public static function clean(array $values, bool $strict = true): array
    {
        $fields = [];
        foreach (['phone', 'email', 'website'] as $name) {
            $value = $values[$name] ?? '';
            if (!is_string($value)) {
                throw new InvalidArgumentException('Format de contact incorrect.');
            }
            $value = trim($value);
            if ($name === 'phone') {
                $value = str_replace([' ', '.', '-', '(0)'], '', $value);
            }
            $valid = match ($name) {
                'phone' => preg_match('/^(?:0[1-9][0-9]{8}|\+[1-9][0-9]{7,14})$/D', $value),
                'email' => strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL)
                    && !str_contains($value, '%'),
                'website' => strlen($value) <= 500 && filter_var($value, FILTER_VALIDATE_URL)
                    && in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true)
                    && parse_url($value, PHP_URL_USER) === null
                    && preg_match('/\.[a-z]{2,}$/iD', (string) parse_url($value, PHP_URL_HOST)),
            };
            if ($strict && !$valid && $value !== '') {
                throw new InvalidArgumentException('Vérifiez le téléphone, l’e-mail et le site (https://…).');
            }
            $fields[$name] = $valid ? $value : '';
        }
        return $fields;
    }

    /** @param array<string,mixed> $row
     * @return array<string,string>
     */
    public function get(array $row): array
    {
        $id = $row['public_id'];
        $hidden = $this->app->prepare('SELECT 1 FROM hidden_directory_contacts WHERE profile=?');
        $hidden->execute([$id]);
        if ($hidden->fetchColumn()) {
            return [];
        }
        $owner = $this->app->prepare("SELECT phone,email,website,edited_at FROM directory_claims
            WHERE profile=? AND status='approved' AND edited_at IS NOT NULL");
        $owner->execute([$id]);
        if ($contact = $owner->fetch(PDO::FETCH_ASSOC)) {
            return self::clean($contact) + ['checked' => substr($contact['edited_at'], 0, 10)];
        }
        if (!is_file($this->file)) {
            return [];
        }
        $db = new PDO('sqlite:' . $this->file);
        $stmt = $db->prepare("SELECT * FROM contacts WHERE public_id=? AND snapshot=? AND street=?
            AND postal_code=? AND checked BETWEEN date('now','-30 days') AND date('now')");
        $stmt->execute([$id, $row['snapshot'], $row['street'], $row['postal_code']]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);
        return $contact ? self::clean($contact, false) + [
            'source' => $contact['source'], 'checked' => $contact['checked'],
        ] : [];
    }
}
