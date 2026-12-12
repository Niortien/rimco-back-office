<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;

/**
 * Force le HTTPS (activé par défaut en production, voir FORCE_HTTPS) :
 *   - lecture (GET, HEAD) : redirection 301 vers la même adresse en https ;
 *   - écriture (POST…) : refusée, car rediriger renverrait en clair des données déjà parties en clair
 *     et beaucoup de clients transforment un POST redirigé en GET.
 *
 * L'adresse de redirection est construite à partir d'APP_URL, jamais de l'en-tête Host (falsifiable).
 * Derrière un proxy ou un CDN qui termine le HTTPS, le serveur web doit transmettre HTTPS=on à PHP
 * (Apache : SetEnvIf X-Forwarded-Proto https HTTPS=on ; Nginx : fastcgi_param HTTPS on).
 */
final class HttpsMiddleware implements Middleware
{
    public function __construct(
        private readonly bool $enabled,
        private readonly string $appUrl,
    ) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        if (!$this->enabled || $request->isSecure()) {
            return $next($request);
        }

        $host = parse_url($this->appUrl, PHP_URL_HOST);
        $port = parse_url($this->appUrl, PHP_URL_PORT);

        // Middleware global : il s'exécute avant le routage, donc il répond lui-même au lieu de lever une exception.
        if (!$request->isReadOnly() || !is_string($host) || $host === '') {
            return Response::error(403, 'HTTPS obligatoire : renvoie la requête en https://.', 'HTTPS_REQUIRED');
        }

        $url = 'https://' . $host . (is_int($port) && $port !== 443 ? ':' . $port : '') . $request->rawUri();

        return Response::redirect($url, 301);
    }
}
