<?php

declare(strict_types=1);

$dsn = $_ENV['DATABASE_DSN'] ?? getenv('DATABASE_DSN') ?: 'sqlite:var/database/app.sqlite';

return [
    'environment' => $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'development',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?: false, FILTER_VALIDATE_BOOL),
    'database' => [
        'dsn' => \App\Infrastructure\Database\ConnectionFactory::resolveDsn($dsn, dirname(__DIR__)),
        'user' => $_ENV['DATABASE_USER'] ?? getenv('DATABASE_USER') ?: null,
        'password' => $_ENV['DATABASE_PASSWORD'] ?? getenv('DATABASE_PASSWORD') ?: null,
    ],
    'video' => [
        'token_secret' => $_ENV['VIDEO_TOKEN_SECRET'] ?? getenv('VIDEO_TOKEN_SECRET') ?: 'development-video-secret-change-me-32chars',
    ],
    'payment' => [
        'webhook_secret' => $_ENV['PAYMENT_WEBHOOK_SECRET'] ?? getenv('PAYMENT_WEBHOOK_SECRET') ?: 'development-payment-webhook-secret-32chars',
    ],
];
