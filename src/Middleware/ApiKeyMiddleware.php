<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Modules\Sites\SiteRepository;

/**
 * Authentifie le site appelant l'API grâce au header X-Site-Key.
 * La base ne stocke que l'empreinte SHA-256 de la clé : une fuite de la base ne révèle pas les clés.
 * Le site authentifié est ensuite disponible via $request->attribute('site').
 */
final class ApiKeyMiddleware implements Middleware
{
    public const string HEADER = 'X-Site-Key';

    public function __construct(private readonly SiteRepository $sites) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null || strlen($key) < 32) {
            throw HttpException::unauthorized('Clé de site manquante ou invalide.', 'INVALID_API_KEY');
        }

        $site = $this->sites->findActiveByKeyHash(hash('sha256', $key));

        if ($site === null) {
            throw HttpException::unauthorized('Clé de site manquante ou invalide.', 'INVALID_API_KEY');
        }

        return $next($request->withAttribute('site', $site));
    }
}
