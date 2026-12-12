<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Audit\AuditResultat;
use App\Modules\Users\User;
use App\Shared\Auth\Authorizer;
use App\Shared\Enums\Permission;
use LogicException;

/**
 * Exige au moins une des permissions données, côté serveur, avant d'atteindre le contrôleur.
 * Déclaration dans routes/ : CanMiddleware::class . ':leads.read_all,leads.read_assigned' (une seule suffit).
 * Se place après AuthMiddleware. Un refus est noté dans le journal d'audit.
 */
final class CanMiddleware implements Middleware
{
    public function __construct(private readonly AuditLog $audit) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        if ($args === []) {
            throw new LogicException('CanMiddleware sans permission : déclarer au moins une permission sur la route.');
        }

        $permissions = array_map(
            static fn(string $value): Permission => Permission::tryFrom(trim($value))
                ?? throw new LogicException(sprintf('Permission inconnue sur la route : « %s ».', $value)),
            $args,
        );

        $user = $request->attribute('user');

        if (!$user instanceof User) {
            throw HttpException::unauthorized();
        }

        if (!Authorizer::allowsAny($user, ...$permissions)) {
            $this->audit->record($user->id, AuditAction::AccesRefuse, 'route', null, AuditResultat::Refus, [
                'methode' => $request->method,
                'chemin' => $request->path,
                'role' => $user->role->value,
            ]);

            throw HttpException::forbidden('Ton rôle ne permet pas d\'accéder à cette page.');
        }

        return $next($request);
    }
}
