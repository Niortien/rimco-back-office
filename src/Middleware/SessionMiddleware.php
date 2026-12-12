<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Core\Session\Session;
use App\Core\View\View;

/**
 * Démarre la session pour les écrans du back-office (jamais pour l'API, qui reste sans état).
 */
final class SessionMiddleware implements Middleware
{
    public function __construct(
        private readonly Session $session,
        private readonly View $view,
    ) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $this->session->start($request->isSecure());
        $this->view->share('flashSuccess', $this->session->getFlash('success'));
        $this->view->share('flashError', $this->session->getFlash('error'));

        return $next($request);
    }
}
