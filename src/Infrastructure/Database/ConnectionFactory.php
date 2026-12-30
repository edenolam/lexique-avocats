<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

final class ConnectionFactory
{
    public static function resolveDsn(string $dsn, string $root): string
    {
        if (!str_starts_with($dsn, 'sqlite:')) {
            return $dsn;
        }
        $path = substr($dsn, 7);
        if ($path === '' || $path === ':memory:' || str_starts_with($path, 'file:') || str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return $dsn;
        }
        return 'sqlite:' . $root . DIRECTORY_SEPARATOR . $path;
    }

    /** @param array{dsn: string, user: ?string, password: ?string} $config */
    public static function create(array $config): PDO
    {
        $connection = new PDO($config['dsn'], $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if ($connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $connection->exec('PRAGMA foreign_keys = ON');
        }

        return $connection;
    }
}
