<?php

declare(strict_types=1);

use App\Application\Notification\Dispatch\DispatchPendingNotifications;
use App\Infrastructure\Config\EnvironmentLoader;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Notification\Delivery\ConsoleNotificationSender;
use App\Infrastructure\Notification\Persistence\PdoNotificationOutboxRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
EnvironmentLoader::load($root . '/.env');
$config = require $root . '/config/app.php';
$dispatcher = new DispatchPendingNotifications(
    new PdoNotificationOutboxRepository(ConnectionFactory::create($config['database'])),
    new ConsoleNotificationSender(),
);
fwrite(STDOUT, sprintf("%d notification(s) traitée(s).\n", $dispatcher->execute()));
