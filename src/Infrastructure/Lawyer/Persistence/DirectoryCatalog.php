<?php

declare(strict_types=1);

namespace App\Infrastructure\Lawyer\Persistence;

use App\Presentation\Http\DirectoryLinks;
use PDO;

final class DirectoryCatalog
{
    private const SIZE = 50;

    /** @var array<string, array{parent:string,label:string,amount:int}> */
    public array $pages = [];

    /** @var array<string, array<string,string>> */
    public array $children = [];

    /** @var array<string,list<array<string,mixed>>> */
    private array $local = [];

    public function __construct(PDO $app, private readonly ?PDO $cnb)
    {
        if ($cnb?->query("SELECT 1 FROM sqlite_master WHERE name='browse_pages'")->fetchColumn()) {
            foreach ($cnb->query('SELECT * FROM browse_pages') as $row) {
                $this->pages[$row['path']] = [
                    'parent' => $row['parent'], 'label' => $row['label'], 'amount' => $row['amount'],
                ];
            }
        }
        $rows = $app->query("SELECT 'p'||id AS token, first_name,last_name,bar_name,city,postal_code,
            (SELECT group_concat(s.name,'|') FROM specialties s JOIN lawyer_specialties ls
            ON s.id=ls.specialty_id WHERE ls.lawyer_id=lawyers.id) AS specialties
            FROM lawyers WHERE status='published' ORDER BY last_name,first_name,id");
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            foreach (DirectoryLinks::categories($row) as $path => [$parent, $label]) {
                $this->local[$path][] = $row;
                $this->pages[$path] ??= ['parent' => $parent, 'label' => $label, 'amount' => 0];
                ++$this->pages[$path]['amount'];
            }
        }
        foreach ($this->pages as $path => $entry) {
            $parent = $entry['parent'];
            $this->children[$parent][$path] = $entry['label'];
            if (!isset(DirectoryLinks::HUBS[$parent])) {
                $this->children['/avocats/' . basename($path)][$path] = $this->pages[$parent]['label'];
            }
        }
        foreach ($this->children as &$group) {
            natcasesort($group);
        }
    }

    public function countPages(string $path): int
    {
        if ($path === DirectoryLinks::HOME) {
            return 1;
        }
        if (isset(DirectoryLinks::HUBS[$path])) {
            return max(1, (int) ceil(count($this->children[$path] ?? []) / self::SIZE));
        }
        return (int) ceil(($this->pages[$path]['amount'] ?? 0) / self::SIZE);
    }

    /** @return iterable<string> */
    public function urls(): iterable
    {
        foreach ([DirectoryLinks::HOME, ...array_keys(DirectoryLinks::HUBS), ...array_keys($this->pages)] as $path) {
            for ($n = 1; $n <= $this->countPages($path); ++$n) {
                yield DirectoryLinks::page($path, $n);
            }
        }
    }

    /** @return array<string,string> */
    public function links(string $path, int $page): array
    {
        $children = $this->children[$path] ?? [];
        return isset(DirectoryLinks::HUBS[$path])
            ? array_slice($children, ($page - 1) * self::SIZE, self::SIZE, true)
            : $children;
    }

    /** @return iterable<array<string,mixed>> */
    public function members(string $path, int $page): iterable
    {
        $offset = ($page - 1) * self::SIZE;
        $local = $this->local[$path] ?? [];
        $slice = array_slice($local, $offset, self::SIZE);
        yield from $slice;
        $limit = self::SIZE - count($slice);
        if (!$this->cnb || !$limit || count($local) === $this->pages[$path]['amount']) {
            return;
        }
        $stmt = $this->cnb->prepare("SELECT first_name,last_name,city,postal_code,bar_name,'c'||public_id AS token
            FROM browse_members m JOIN directory d ON d.rowid=m.profile
            WHERE m.path=? AND m.position>=? ORDER BY m.position LIMIT $limit");
        $stmt->execute([$path, max(1, $offset - count($local) + 1)]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }
}
