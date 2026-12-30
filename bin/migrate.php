<?php

declare(strict_types=1);

use App\Infrastructure\Config\EnvironmentLoader;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Database\MigrationRunner;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
EnvironmentLoader::load($root . '/.env');
$config = require $root . '/config/app.php';

$connection = ConnectionFactory::create($config['database']);
$runner = new MigrationRunner($connection, $root . '/database/migrations');
foreach ($runner->apply() as $name) {
    fwrite(STDOUT, sprintf("Migration appliquée : %s\n", $name));
}
