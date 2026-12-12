<?php

declare(strict_types=1);

namespace App\Core\Routing;

use App\Core\Http\HttpException;
use App\Core\Http\Request;

/**
 * Associe une méthode + un chemin à un contrôleur.
 *
 *   $router->get('/leads/{id:\d+}', [LeadController::class, 'show']);
 *   $router->group('/api/v1', [ApiKeyMiddleware::class], function (Router $r) { ... });
 *
 * Un middleware paramétré s'écrit « Classe:argument », ex. RateLimitMiddleware::class . ':login'.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    private string $prefix = '';

    /** @var list<string> */
    private array $middleware = [];

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add(['GET', 'HEAD'], $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add(['POST'], $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    public function patch(string $path, array $handler, array $middleware = []): void
    {
        $this->add(['PATCH'], $path, $handler, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    public function delete(string $path, array $handler, array $middleware = []): void
    {
        $this->add(['DELETE'], $path, $handler, $middleware);
    }

    /**
     * @param list<string>          $middleware
     * @param callable(self): void  $routes
     */
    public function group(string $prefix, array $middleware, callable $routes): void
    {
        $previousPrefix = $this->prefix;
        $previousMiddleware = $this->middleware;

        $this->prefix = rtrim($previousPrefix . $prefix, '/');
        $this->middleware = [...$previousMiddleware, ...$middleware];

        $routes($this);

        $this->prefix = $previousPrefix;
        $this->middleware = $previousMiddleware;
    }

    /**
     * Toutes les routes déclarées (utilisé par le test qui vérifie que la documentation OpenAPI est complète).
     *
     * @return list<Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    public function match(Request $request): RouteMatch
    {
        $allowed = [];

        foreach ($this->routes as $route) {
            $params = $route->match($request->path);

            if ($params === null) {
                continue;
            }

            if (in_array($request->method, $route->methods, true)) {
                return new RouteMatch($route, $params);
            }

            $allowed = [...$allowed, ...$route->methods];
        }

        if ($allowed !== []) {
            throw new HttpException(405, 'Méthode non autorisée.', 'METHOD_NOT_ALLOWED', [], [
                'Allow' => implode(', ', array_unique($allowed)),
            ]);
        }

        throw HttpException::notFound('Page introuvable.');
    }

    /**
     * @param list<string>                     $methods
     * @param array{0: class-string, 1: string} $handler
     * @param list<string>                     $middleware
     */
    private function add(array $methods, string $path, array $handler, array $middleware): void
    {
        $fullPath = Request::normalizePath($this->prefix . '/' . ltrim($path, '/'));

        $this->routes[] = new Route($methods, $fullPath, $handler, [...$this->middleware, ...$middleware]);
    }
}
