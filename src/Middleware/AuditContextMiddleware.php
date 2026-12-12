<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Modules\Audit\AuditContext;

/**
 * Note l'adresse IP et le navigateur de la requête pour le journal d'audit (contexte technique minimal).
 */
final class AuditContextMiddleware implements Middleware
{
    public function __construct(private readonly AuditContext $context) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $this->context->fill($request->ip(), $request->header('User-Agent'));

        return $next($request);
    }
}
