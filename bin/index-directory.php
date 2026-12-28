<?php

declare(strict_types=1);

use App\Presentation\Http\DirectoryLinks;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!isset($argv) || count($argv) !== 2 || !is_file($argv[1])) {
    throw new InvalidArgumentException('Indiquer une copie privée de cnb.sqlite');
}
$db = new PDO('sqlite:' . $argv[1]);
$db->beginTransaction();
$db->exec('DROP TABLE IF EXISTS browse_members');
$db->exec('DROP TABLE IF EXISTS browse_pages');
$db->exec('CREATE TABLE browse_pages(path TEXT PRIMARY KEY, parent TEXT, label TEXT, amount INTEGER) WITHOUT ROWID');
$db->exec('CREATE TABLE browse_members(path TEXT, position INTEGER, profile INTEGER, PRIMARY KEY(path, position)) WITHOUT ROWID');
$member = $db->prepare('INSERT INTO browse_members VALUES(?,?,?)');
$page = $db->prepare('INSERT INTO browse_pages VALUES(?,?,?,?)');
$pages = [];
$rows = $db->query('SELECT rowid,city_key,bar_name,specialties FROM directory ORDER BY last_name,first_name,public_id');
while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
    foreach (DirectoryLinks::categories($row) as $path => [$parent, $label]) {
        $pages[$path] ??= [$path, $parent, $label, 0];
        $member->execute([$path, ++$pages[$path][3], $row['rowid']]);
    }
}
foreach ($pages as $entry) {
    $page->execute($entry);
}
$db->commit();
printf("%d catégories indexées.\n", count($pages));
