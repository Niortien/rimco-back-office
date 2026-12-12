<?php

declare(strict_types=1);

use App\Middleware\HttpsMiddleware;
use App\Middleware\SecurityHeadersMiddleware;

/*
 * Middlewares appliqués à TOUTES les requêtes, avant le routage.
 * Les middlewares propres à un groupe de routes sont déclarés dans routes/.
 */
return [
    SecurityHeadersMiddleware::class,
    HttpsMiddleware::class,
];
