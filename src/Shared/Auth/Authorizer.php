<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use App\Core\Http\HttpException;
use App\Modules\Users\User;
use App\Shared\Enums\Permission;

/**
 * Vérification des droits dans les services : refuse (403) si l'utilisateur n'a AUCUNE des permissions demandées.
 * Le périmètre (sites) se vérifie en plus avec User::canAccessSite() ; une ressource hors périmètre répond 404.
 */
final class Authorizer
{
    public static function require(User $user, Permission ...$anyOf): void
    {
        if (!self::allowsAny($user, ...$anyOf)) {
            throw HttpException::forbidden('Ton rôle ne permet pas cette action.');
        }
    }

    public static function allowsAny(User $user, Permission ...$anyOf): bool
    {
        foreach ($anyOf as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
