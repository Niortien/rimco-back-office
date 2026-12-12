<?php

declare(strict_types=1);

namespace App\Shared\Enums;

enum Role: string
{
    /** Voit et gère tous les sites. */
    case Admin = 'ADMIN';
    /** Responsable : voit les sites qui lui sont attribués. */
    case Manager = 'MANAGER';
    /** Commercial : traite les demandes des sites qui lui sont attribués. */
    case Commercial = 'COMMERCIAL';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Manager => 'Responsable',
            self::Commercial => 'Commercial',
        };
    }

    public function seesAllSites(): bool
    {
        return $this === self::Admin;
    }

    public function canManageMedia(): bool
    {
        return $this !== self::Commercial;
    }

    /**
     * Catalogue : créer et modifier les modèles et leurs versions (dans les marques de ses sites).
     * Le commercial consulte seulement (prix et fiches pour répondre aux clients).
     */
    public function canEditCatalogue(): bool
    {
        return $this !== self::Commercial;
    }

    /**
     * Catalogue : créer, modifier, supprimer une marque et ses liaisons aux sites.
     */
    public function canManageMarques(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Contenu (articles, pages) : créer, modifier, publier, archiver le contenu de ses sites.
     * Le commercial le consulte seulement (promotions en cours pour répondre aux clients).
     */
    public function canEditContenu(): bool
    {
        return $this !== self::Commercial;
    }

    /**
     * Entretien (rendez-vous d'atelier) : créer, confirmer, reprogrammer, assigner, changer le statut et écrire le
     * compte rendu sur ses sites. C'est le métier du commercial au service après-vente : tous les rôles le peuvent.
     */
    public function canManageEntretien(): bool
    {
        return true;
    }

    /**
     * Entretien : suppression physique d'un rendez-vous (annulé seulement). Les autres rôles annulent.
     */
    public function canDeleteRendezVous(): bool
    {
        return $this === self::Admin;
    }
}
