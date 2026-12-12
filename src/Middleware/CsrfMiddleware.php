<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Core\Session\Csrf;
use App\Core\View\View;

/**
 * Refuse toute requête d'écriture (POST, PATCH, DELETE) sans jeton CSRF valide.
 * À placer après SessionMiddleware.
 */
final class CsrfMiddleware implements Middleware
{
    public function __construct(
        private readonly Csrf $csrf,
        private readonly View $view,
    ) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $this->view->share('csrfToken', $this->csrf->token());

        if (!$request->isReadOnly()) {
            $submitted = $request->header(Csrf::HEADER) ?? $request->input(Csrf::FIELD);

            if (!$this->csrf->isValid(is_string($submitted) ? $submitted : null)) {
                throw new HttpException(419, 'Session expirée. Recharge la page et réessaie.', 'CSRF_TOKEN_MISMATCH');
            }
        }

        return $next($request);
    }
}
