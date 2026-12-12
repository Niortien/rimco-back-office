<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Modules\Users\User;

/**
 * Droits sur le catalogue, en un seul endroit (classe pure, testée dans tests/Unit/Catalogue) :
 *
 *   - ADMIN      : tout, y compris les marques et leurs liaisons aux sites ;
 *   - MANAGER    : crée et modifie modèles et versions des marques affichées par SES sites ;
 *   - COMMERCIAL : consulte (prix, fiches) les marques de ses sites, sans rien modifier.
 *
 * Une marque qu'aucun des sites de l'utilisateur n'affiche est « hors périmètre » : 404, comme les demandes.
 */
final class CatalogueAccess
{
    public static function canView(User $user, Marque $marque): bool
    {
        return $user->role->seesAllSites() || array_intersect($user->siteIds, $marque->siteIds) !== [];
    }

    public static function canEditModeles(User $user, Marque $marque): bool
    {
        return $user->role->canEditCatalogue() && self::canView($user, $marque);
    }

    public static function canManageMarques(User $user): bool
    {
        return $user->role->canManageMarques();
    }

    /**
     * Sites dont les images peuvent illustrer un modèle de cette marque (en plus des images partagées) :
     * ceux qui affichent la marque, limités aux sites de l'utilisateur s'il n'est pas administrateur.
     * Ainsi, l'API ne sert jamais l'image d'un site qui n'affiche pas la marque.
     *
     * @return list<string>
     */
    public static function imageSiteIds(User $user, Marque $marque): array
    {
        return $user->role->seesAllSites()
            ? $marque->siteIds
            : array_values(array_intersect($marque->siteIds, $user->siteIds));
    }
}
