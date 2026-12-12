<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Auth\Policy;

/**
 * Rôles métier. Les droits de chaque rôle sont définis dans App\Shared\Auth\Policy ;
 * les méthodes canX() ci-dessous ne font que la lire (elles restent pour les modules existants).
 */
enum Role: string
{
    /** Gère la plateforme, les accès, les intégrations. Voit tous les sites. MFA obligatoire. */
    case SuperAdmin = 'SUPER_ADMIN';
    /** Pilote les sites, campagnes et résultats de son périmètre. */
    case DirectionMarketing = 'DIRECTION_MARKETING';
    /** Gère contenus et médias de ses sites. */
    case Marketeer = 'MARKETEER';
    /** Traite les demandes et l'atelier de ses sites. */
    case Commercial = 'COMMERCIAL';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::DirectionMarketing => 'Direction Marketing',
            self::Marketeer => 'Marketeur',
            self::Commercial => 'Commercial',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Plateforme, marques, utilisateurs, intégrations, journal d\'audit. Tous les sites.',
            self::DirectionMarketing => 'Chiffres agrégés, contenus, catalogue et médias de ses sites. Pas de coordonnées de prospects.',
            self::Marketeer => 'Contenus, catalogue et médias de ses sites, résultats agrégés. Pas de coordonnées de prospects.',
            self::Commercial => 'Demandes et rendez-vous d\'atelier de ses sites. Pas de contenus ni de réglages.',
        };
    }

    public function allows(Permission $permission): bool
    {
        return Policy::allows($this, $permission);
    }

    /** La double authentification (TOTP) est exigée pour ce rôle. */
    public function requiresMfa(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** Périmètre : tous les sites, sans attribution. Les autres rôles voient seulement leurs sites. */
    public function seesAllSites(): bool
    {
        return $this === self::SuperAdmin;
    }

    public function canManageMedia(): bool
    {
        return $this->allows(Permission::MediaManage);
    }

    public function canEditCatalogue(): bool
    {
        return $this->allows(Permission::CatalogueEdit);
    }

    public function canManageMarques(): bool
    {
        return $this->allows(Permission::BrandsManage);
    }

    public function canEditContenu(): bool
    {
        return $this->allows(Permission::ContentEdit);
    }

    public function canManageEntretien(): bool
    {
        return $this->allows(Permission::EntretienManage);
    }

    public function canDeleteRendezVous(): bool
    {
        return $this->allows(Permission::EntretienDelete);
    }

    /** Voir les demandes individuelles (coordonnées comprises). */
    public function canReadLeads(): bool
    {
        return $this->allows(Permission::LeadsReadAll) || $this->allows(Permission::LeadsReadAssigned);
    }
}
