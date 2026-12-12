<?php

declare(strict_types=1);

/*
 * Démarrage des tests : ils ne touchent JAMAIS la base principale.
 *   - base de test = DB_TEST_DATABASE, ou <DB_DATABASE>_test par défaut ;
 *   - refus net si APP_ENV=production ou si la base de test est la base principale.
 * Créer la base de test une fois : php bin/console.php db:test-setup
 */

use App\Core\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');

if (Env::get('APP_ENV', 'production') === 'production') {
    fwrite(STDERR, "Tests refusés : APP_ENV=production. Les tests ne tournent que sur un poste de développement.\n");
    exit(1);
}

$main = (string) Env::get('DB_DATABASE', 'rimco_backoffice');
$test = (string) (Env::get('DB_TEST_DATABASE') ?? $main . '_test');

if ($test === '' || $test === $main) {
    fwrite(STDERR, "Tests refusés : DB_TEST_DATABASE doit être différente de DB_DATABASE.\n");
    exit(1);
}

// Les variables d'environnement réelles sont prioritaires sur le fichier .env (voir Env::get).
putenv('DB_DATABASE=' . $test);
