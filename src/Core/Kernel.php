<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Routing\Router;
use App\Core\View\View;
use LogicException;
use Throwable;

/**
 * Cœur HTTP : middlewares globaux → routage → middlewares de la route → contrôleur.
 * Toute exception devient une réponse propre (JSON pour l'API, page HTML sinon).
 */
final class Kernel
{
    private readonly Router $router;

    public function __construct(private readonly Application $app)
    {
        $this->router = new Router();

        foreach (['routes/api.php', 'routes/admin.php'] as $file) {
            /** @var callable(Router): void $register */
            $register = require $app->path($file);
            $register($this->router);
        }
    }

    public function handle(Request $request): Response
    {
        /** @var list<string> $global */
        $global = $this->app->config('middleware', []);

        return $this->pipeline($global, fn(Request $r): Response => $this->dispatch($r))($request);
    }

    private function dispatch(Request $request): Response
    {
        try {
            $match = $this->router->match($request);
            $request = $request->withRouteParams($match->params);
            [$class, $method] = $match->route->handler;

            $controller = fn(Request $r): Response => $this->callController($class, $method, $r);

            return $this->pipeline($match->route->middleware, $controller)($request);
        } catch (Throwable $exception) {
            return $this->renderException($request, $exception);
        }
    }

    /**
     * @param list<string>                $middleware
     * @param callable(Request): Response $core
     *
     * @return callable(Request): Response
     */
    private function pipeline(array $middleware, callable $core): callable
    {
        $next = $core;

        foreach (array_reverse($middleware) as $declaration) {
            $parts = explode(':', $declaration, 2);
            $class = $parts[0];
            $argument = $parts[1] ?? null;

            if (!class_exists($class)) {
                throw new LogicException(sprintf('Middleware introuvable : %s', $class));
            }

            $instance = $this->app->get($class);

            if (!$instance instanceof Middleware) {
                throw new LogicException(sprintf('%s doit implémenter %s.', $class, Middleware::class));
            }

            $args = $argument === null ? [] : explode(',', $argument);
            $next = static fn(Request $r): Response => $instance->process($r, $next, $args);
        }

        return $next;
    }

    /**
     * @param class-string $class
     */
    private function callController(string $class, string $method, Request $request): Response
    {
        $controller = $this->app->get($class);

        if (!method_exists($controller, $method)) {
            throw new LogicException(sprintf('%s::%s n\'existe pas.', $class, $method));
        }

        $response = $controller->{$method}($request);

        if (!$response instanceof Response) {
            throw new LogicException(sprintf('%s::%s doit retourner une Response.', $class, $method));
        }

        return $response;
    }

    private function renderException(Request $request, Throwable $exception): Response
    {
        $debug = (bool) $this->app->config('app.debug', false);

        if ($exception instanceof HttpException) {
            $status = $exception->status;
            $message = $exception->getMessage();
            $code = $exception->errorCode;
            $details = $exception->details;
            $headers = $exception->headers;
        } else {
            // Référence commune au journal et au message affiché : l'utilisateur la transmet, on retrouve le détail.
            $reference = bin2hex(random_bytes(4));

            $this->app->get(Logger::class)->error($exception->getMessage(), [
                'reference' => $reference,
                'exception' => $exception::class,
                'file' => $exception->getFile() . ':' . $exception->getLine(),
                'path' => $request->path,
            ]);

            $status = 500;
            $message = $debug
                ? $exception->getMessage()
                : sprintf('Erreur serveur. Réessaie dans quelques secondes (référence %s).', $reference);
            $code = 'INTERNAL_ERROR';
            $details = $debug ? ['exception' => $exception::class, 'file' => $exception->getFile() . ':' . $exception->getLine()] : [];
            $headers = [];
        }

        if ($request->expectsJson()) {
            return Response::error($status, $message, $code, $details, $headers);
        }

        $html = $this->app->get(View::class)->render('errors/error', [
            'title' => 'Erreur ' . $status,
            'status' => $status,
            'message' => $message,
        ], 'layouts/guest');

        $response = Response::html($html, $status);

        // Mêmes en-têtes que la version JSON (ex. Retry-After sur une 429) : le navigateur sait combien de temps attendre.
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
