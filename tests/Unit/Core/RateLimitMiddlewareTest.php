<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\RateLimiter;
use App\Middleware\RateLimitMiddleware;
use App\Modules\Sites\Site;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Les formulaires des sites arrivent tous depuis le serveur du site : sans l'adresse du visiteur,
 * un robot épuiserait le compteur commun et bloquerait les demandes des vrais clients.
 */
final class RateLimitMiddlewareTest extends TestCase
{
    private const string SERVER_IP = '10.0.0.5';

    private string $directory;
    private RateLimitMiddleware $middleware;
    private Site $site;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rimco-ratelimit-' . bin2hex(random_bytes(4));
        $this->middleware = new RateLimitMiddleware(new RateLimiter($this->directory), [
            'par_visiteur' => [2, 600],
            'par_site' => [3, 3600, 'site'],
        ]);
        $this->site = new Site('01900000-0000-7000-8000-000000000001', 'kia', 'Kia', 'kia.test', true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    #[Test]
    public function unRobotNeBloquePasLesAutresVisiteursDuMemeSite(): void
    {
        $this->send('par_visiteur', '203.0.113.7');
        $this->send('par_visiteur', '203.0.113.7');
        self::assertSame(429, $this->statusOf('par_visiteur', '203.0.113.7'));

        // Même serveur de site, autre visiteur : toujours accepté.
        self::assertSame(200, $this->statusOf('par_visiteur', '198.51.100.20'));
    }

    #[Test]
    public function uneAdresseInvalideRetombeSurLAdresseDuServeur(): void
    {
        $this->send('par_visiteur', 'pas-une-ip');
        $this->send('par_visiteur', '');

        // Les deux appels ont compté pour l'adresse du serveur du site.
        self::assertSame(429, $this->statusOf('par_visiteur', null));
    }

    #[Test]
    public function lEnTeteEstIgnoreSansSiteAuthentifie(): void
    {
        $this->send('par_visiteur', '203.0.113.1', withSite: false);
        $this->send('par_visiteur', '203.0.113.2', withSite: false);

        // Écran de connexion : changer l'en-tête ne contourne pas la limite par adresse.
        self::assertSame(429, $this->statusOf('par_visiteur', '203.0.113.3', withSite: false));
    }

    #[Test]
    public function lePlafondDuSiteCompteTousLesVisiteurs(): void
    {
        $this->send('par_site', '203.0.113.1');
        $this->send('par_site', '203.0.113.2');
        $this->send('par_site', '203.0.113.3');

        self::assertSame(429, $this->statusOf('par_site', '203.0.113.4'));
    }

    private function send(string $limit, ?string $clientIp, bool $withSite = true): void
    {
        self::assertSame(200, $this->statusOf($limit, $clientIp, $withSite));
    }

    private function statusOf(string $limit, ?string $clientIp, bool $withSite = true): int
    {
        $request = new Request(
            method: 'POST',
            path: '/api/v1/leads',
            headers: $clientIp === null ? [] : ['x-client-ip' => $clientIp],
            server: ['REMOTE_ADDR' => self::SERVER_IP],
            attributes: $withSite ? ['site' => $this->site] : [],
        );

        try {
            return $this->middleware->process($request, static fn(): Response => Response::json([]), [$limit])->status();
        } catch (HttpException $exception) {
            return $exception->status;
        }
    }
}
