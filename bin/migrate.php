<?php

declare(strict_types=1);

use App\Infrastructure\Config\EnvironmentLoader;
use App\Infrastructure\Database\ConnectionFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
EnvironmentLoader::load($root . '/.env');
$config = require $root . '/config/app.php';
$dsn = $config['database']['dsn'];

if (str_starts_with($dsn, 'sqlite:')) {
    $databasePath = substr($dsn, strlen('sqlite:'));
    if (!str_starts_with($databasePath, DIRECTORY_SEPARATOR)) {
        $config['database']['dsn'] = 'sqlite:' . $root . '/' . $databasePath;
    }
}

$connection = ConnectionFactory::create($config['database']);
$connection->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(255) PRIMARY KEY, executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');

foreach (glob($root . '/database/migrations/*.sql') ?: [] as $file) {
    $name = basename($file);
    $statement = $connection->prepare('SELECT COUNT(*) FROM migrations WHERE name = :name');
    $statement->execute(['name' => $name]);
    if ((int) $statement->fetchColumn() > 0) {
        continue;
    }

    $connection->beginTransaction();
    try {
        $connection->exec((string) file_get_contents($file));
        $statement = $connection->prepare('INSERT INTO migrations (name) VALUES (:name)');
        $statement->execute(['name' => $name]);
        $connection->commit();
        fwrite(STDOUT, sprintf("Migration appliquée : %s\n", $name));
    } catch (Throwable $exception) {
        $connection->rollBack();
        throw $exception;
    }
}
