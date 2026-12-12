<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Http\Request;
use App\Core\Kernel;

/*
 * Point d'entrée unique : toutes les requêtes passent ici (voir .htaccess / config Nginx).
 */

// Serveur PHP intégré (développement) : servir directement les fichiers existants (CSS, JS, images).
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . (parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

    if ($file !== __FILE__ && is_file($file) && !str_contains($file, '..')) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

$app = Application::boot(dirname(__DIR__));

(new Kernel($app))->handle(Request::fromGlobals())->send();
