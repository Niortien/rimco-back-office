<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Core\RateLimiter;
use App\Modules\Sites\Site;
use LogicException;

/**
 * Limite les requêtes d'écriture. Usage dans une route : RateLimitMiddleware::class . ':login'
 * (le nom renvoie à app.rate_limits dans config/app.php).
 *
 * Portée de chaque limite (3e valeur de la configuration) :
 *   - « client » (par défaut) : par site appelant et par adresse du visiteur ;
 *   - « site » : un seul compteur pour tout le site appelant (plafond global).
 */
final class RateLimitMiddleware implements Middleware
{
    /**
     * Adresse du visiteur transmise par un site authentifié : les formulaires des sites passent par leur serveur,
     * donc REMOTE_ADDR est toujours l'adresse de ce serveur. Sans cet en-tête, tous les visiteurs d'un site
     * partageraient le même compteur et un robot pourrait bloquer les demandes des vrais clients.
     */
    public const string CLIENT_IP_HEADER = 'X-Client-IP';

    private const string SCOPE_CLIENT = 'client';
    private const string SCOPE_SITE = 'site';

    /**
     * @param array<string, array{0: int, 1: int, 2?: string}> $limits
     */
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly array $limits,
    ) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        if ($request->isReadOnly()) {
            return $next($request);
        }

        $name = $args[0] ?? throw new LogicException('RateLimitMiddleware attend un nom de limite (ex. :login).');
        $limit = $this->limits[$name] ?? throw new LogicException(sprintf('Limite inconnue : %s', $name));
        [$max, $window] = $limit;
        $scope = $limit[2] ?? self::SCOPE_CLIENT;

        $site = $request->attribute('site');
        $siteId = $site instanceof Site ? $site->id : '-';

        $key = match ($scope) {
            self::SCOPE_SITE => implode('|', [$name, $siteId]),
            self::SCOPE_CLIENT => implode('|', [$name, $siteId, self::clientIp($request, $site instanceof Site)]),
            default => throw new LogicException(sprintf('Portée de limite inconnue : %s', $scope)),
        };

        $retryAfter = $this->limiter->hit($key, $max, $window);

        if ($retryAfter > 0) {
            throw HttpException::tooManyRequests($retryAfter);
        }

        return $next($request);
    }

    /**
     * L'en-tête n'est lu que pour un appel authentifié par la clé d'un site : un site ne peut tromper
     * que ses propres compteurs, jamais ceux des autres sites ni ceux de l'écran de connexion.
     * Une valeur qui n'est pas une adresse IP est ignorée.
     */
    private static function clientIp(Request $request, bool $authenticatedSite): string
    {
        if ($authenticatedSite) {
            $forwarded = trim((string) $request->header(self::CLIENT_IP_HEADER));

            if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }

        return $request->ip();
    }
}
