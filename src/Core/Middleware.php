<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Http\Request;
use App\Core\Http\Response;

/**
 * Un middleware reçoit la requête, peut la refuser ou l'enrichir, puis appelle $next.
 */
interface Middleware
{
    /**
     * @param callable(Request): Response $next
     * @param list<string>                $args arguments écrits après « : » dans la déclaration de la route
     */
    public function process(Request $request, callable $next, array $args = []): Response;
}
