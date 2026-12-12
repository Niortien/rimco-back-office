<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Modules\Users\User;

/**
 * Droits sur le contenu (articles, pages), en un seul endroit (classe pure, testée dans tests/Unit/Contenu) :
 *
 *   - SUPER_ADMIN                     : tout, sur tous les sites ;
 *   - DIRECTION_MARKETING, MARKETEER  : créent, modifient, publient, archivent et suppriment (brouillons) le contenu de LEURS sites ;
 *   - COMMERCIAL                      : consulte le contenu de ses sites (promotions en cours), sans rien modifier.
 *
 * Les droits viennent de App\Shared\Auth\Policy (permission content.edit).
 *
 * Un contenu d'un site que l'utilisateur ne voit pas est « hors périmètre » : 404, comme les demandes.
 */
final class ContenuAccess
{
    public static function canView(User $user, string $siteId): bool
    {
        return $user->canAccessSite($siteId);
    }

    public static function canEdit(User $user, string $siteId): bool
    {
        return $user->role->canEditContenu() && $user->canAccessSite($siteId);
    }

    /**
     * Peut créer du contenu sur au moins un site (bouton « Nouvel article », formulaires).
     */
    public static function canCreate(User $user): bool
    {
        return $user->role->canEditContenu() && ($user->role->seesAllSites() || $user->siteIds !== []);
    }

    /**
     * Image utilisable par un contenu de ce site : image partagée (site null) ou image de ce même site.
     * Ainsi l'API ne sert jamais à un site l'image réservée à un autre.
     */
    public static function imageAllowed(?string $mediaSiteId, string $siteId): bool
    {
        return $mediaSiteId === null || $mediaSiteId === $siteId;
    }
}
