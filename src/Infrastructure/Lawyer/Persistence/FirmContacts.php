<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use App\Application\Lawyer\Search\LawyerSearchCriteria;
use PDO;

final readonly class FirmContacts
{
    public function __construct(private PDO $app, private string $directory)
    {
    }

    /** @return array<string,array<string,string>> */
    public function proposals(?string $siren = null): array
    {
        $file = dirname($this->directory) . '/contacts.sqlite';
        if (!is_file($file) || !is_file($this->directory)) {
            return [];
        }
        $index = new PDO('sqlite:' . $file);
        $index->exec('PRAGMA query_only=ON');
        if (!$index->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='firm_candidates'")->fetchColumn()) {
            return [];
        }
        $rows = $index->prepare("SELECT * FROM firm_candidates
            WHERE checked BETWEEN date('now','-30 days') AND date('now')" . ($siren !== null ? ' AND siren=?' : ''));
        $rows->execute($siren !== null ? [$siren] : []);
        $candidates = $rows->fetchAll(PDO::FETCH_ASSOC);
        if (!$candidates) {
            return [];
        }
        $cnb = new PDO('sqlite:' . $this->directory);
        $cnb->exec('PRAGMA query_only=ON');
        if (!$cnb->query("SELECT 1 FROM pragma_table_info('directory') WHERE name='street_extra'")->fetchColumn()) {
            return [];
        }
        $member = $cnb->prepare('SELECT * FROM directory WHERE public_id=?');
        $review = $this->app->prepare("SELECT *, reviewed_at >= datetime('now','-180 days') AS fresh
            FROM firm_contact_reviews WHERE office=?");
        $result = [];
        foreach ($candidates as $row) {
            $member->execute([$row['profile']]);
            $current = $member->fetch(PDO::FETCH_ASSOC);
            // Only the exact CNB record used for the match can supply a contact.
            if (!$current || array_diff_assoc(array_intersect_key($row, $current), $current)) {
                continue;
            }
            $fields = ProfessionalContacts::clean($row, false);
            if (!array_filter($fields) || !preg_match('~^https://www\.openstreetmap\.org/(node|way|relation)/[0-9]+$~D', $row['source'])) {
                continue;
            }
            $address = implode(', ', array_filter([$row['street'], $row['street_extra'], $row['postal_code'], $row['city_key']]));
            $office = hash('sha256', $row['siren'] . '|' . ($row['siret'] ?: LawyerSearchCriteria::key($address)));
            $proposal = hash('sha256', json_encode([$office, $address, $row['siret'], $row['firm_name'], $row['source'], $fields], JSON_THROW_ON_ERROR));
            $review->execute([$office]);
            $decision = $review->fetch(PDO::FETCH_ASSOC);
            $status = 'pending';
            if (
                $decision && ($decision['status'] === 'blocked' ||
                ($decision['proposal'] === $proposal && ($decision['status'] === 'rejected' || $decision['fresh'])))
            ) {
                $status = $decision['status'];
            }
            $result[$proposal] = $fields + [
                'office' => $office, 'proposal' => $proposal, 'status' => $status,
                'profile' => $row['profile'], 'siren' => $row['siren'], 'address' => $address,
                'name' => $row['firm_name'] ?? '', 'source' => $row['source'], 'checked' => $row['checked'],
            ];
        }
        return $result;
    }

    /** @param array<string,list<array<string,mixed>>> $groups
     * @return array<string,array<string,string>>
     */
    public function published(string $siren, array $groups): array
    {
        $byProfile = [];
        foreach ($this->proposals($siren) as $item) {
            $byProfile[$item['profile']] = $item;
        }
        if (!$byProfile) {
            return [];
        }
        $contacts = [];
        foreach ($groups as $key => $rows) {
            $matches = array_intersect_key($byProfile, array_flip(array_column($rows, 'public_id')));
            $item = reset($matches);
            if ($key !== 'unknown' && count($matches) === 1 && $item && $item['status'] === 'approved') {
                $contacts[$key] = $item;
            }
        }
        return $contacts;
    }

    /** @param array<string,string> $item */
    public function decide(array $item, string $status, int $admin): bool
    {
        if ($status === 'restore') {
            $stmt = $this->app->prepare("DELETE FROM firm_contact_reviews WHERE office=? AND status='blocked'");
            $stmt->execute([$item['office']]);
        } else {
            $stmt = $this->app->prepare("INSERT INTO firm_contact_reviews(office,proposal,status,reviewer)
                VALUES(?,?,?,?) ON CONFLICT(office) DO UPDATE SET status=excluded.status,proposal=excluded.proposal,
                reviewer=excluded.reviewer,reviewed_at=CURRENT_TIMESTAMP WHERE firm_contact_reviews.status!='blocked'");
            $stmt->execute([$item['office'], $item['proposal'], $status, $admin]);
        }
        return $stmt->rowCount() === 1;
    }
}
