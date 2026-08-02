<?php

declare(strict_types=1);

use App\Domain\Identity\User;
use App\Domain\Identity\ValueObject\Email;
use App\Infrastructure\Config\EnvironmentLoader;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Identity\Persistence\PdoUserRepository;
use App\Infrastructure\Identity\Security\NativePasswordHasher;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
EnvironmentLoader::load($root . '/.env');
$email = $argv[1] ?? null;
$password = getenv('ADMIN_PASSWORD');
if (!is_string($email) || $email === '' || !is_string($password) || $password === '') {
    fwrite(STDERR, "Usage : ADMIN_PASSWORD='mot-de-passe' php bin/create-admin.php admin@example.com\n");
    exit(1);
}
if (strlen($password) < 12 || preg_match('/[a-z]/', $password) !== 1 || preg_match('/[A-Z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1) {
    fwrite(STDERR, "Le mot de passe doit contenir au moins 12 caractères, une minuscule, une majuscule et un chiffre.\n");
    exit(1);
}

$config = require $root . '/config/app.php';
$dsn = $config['database']['dsn'];
if (str_starts_with($dsn, 'sqlite:') && !str_starts_with(substr($dsn, 7), DIRECTORY_SEPARATOR)) {
    $config['database']['dsn'] = 'sqlite:' . $root . '/' . substr($dsn, 7);
}
$repository = new PdoUserRepository(ConnectionFactory::create($config['database']));
$email = new Email($email);
if ($repository->existsByEmail($email)) {
    fwrite(STDERR, "Cette adresse e-mail est déjà utilisée.\n");
    exit(1);
}
$user = $repository->add(User::createAdmin($email, (new NativePasswordHasher())->hash($password)));
fwrite(STDOUT, sprintf("Administrateur créé : %s (id %d)\n", $user->email->value, $user->id));
