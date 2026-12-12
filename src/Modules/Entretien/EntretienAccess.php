<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Modules\Users\User;
use App\Shared\Enums\StatutRendezVous;

/**
 * Droits sur les rendez-vous d'atelier, en un seul endroit (classe pure, testée dans tests/Unit/Entretien) :
 *
 *   - SUPER_ADMIN : tout, sur tous les sites, y compris supprimer un rendez-vous annulé ;
 *   - COMMERCIAL  : crée, confirme, reprogramme, assigne, change le statut, écrit le compte rendu — sur SES sites ;
 *   - rôles marketing : aucun accès (les rendez-vous contiennent les coordonnées des clients).
 *
 * Les droits viennent de App\Shared\Auth\Policy (permissions entretien.manage, entretien.delete).
 *
 * Un rendez-vous d'un site que l'utilisateur ne voit pas est « hors périmètre » : 404, comme les demandes.
 */
final class EntretienAccess
{
    public static function canView(User $user, string $siteId): bool
    {
        return $user->role->canManageEntretien() && $user->canAccessSite($siteId);
    }

    public static function canEdit(User $user, string $siteId): bool
    {
        return $user->role->canManageEntretien() && $user->canAccessSite($siteId);
    }

    /**
     * Peut créer un rendez-vous sur au moins un site (bouton « Nouveau rendez-vous »).
     */
    public static function canCreate(User $user): bool
    {
        return $user->role->canManageEntretien() && ($user->role->seesAllSites() || $user->siteIds !== []);
    }

    /**
     * Suppression physique : administrateur seulement, et seulement d'un rendez-vous ANNULÉ (une demande qui n'a
     * jamais mené à l'atelier : on ne perd ni compte rendu ni facture). Tout le reste s'annule.
     */
    public static function canDelete(User $user, string $siteId, StatutRendezVous $statut): bool
    {
        return $user->role->canDeleteRendezVous() && $user->canAccessSite($siteId) && $statut === StatutRendezVous::Annule;
    }
}
