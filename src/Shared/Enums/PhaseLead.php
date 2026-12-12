<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Étapes du parcours, regroupant les statuts détaillés (StatutLead::phase()) pour les graphiques.
 */
enum PhaseLead: string
{
    case Nouveau = 'NOUVEAU';
    case EnCours = 'EN_COURS';
    case Avance = 'AVANCE';
    case Converti = 'CONVERTI';
    case Perdu = 'PERDU';

    public function label(): string
    {
        return match ($this) {
            self::Nouveau => 'À contacter',
            self::EnCours => 'En cours',
            self::Avance => 'Essai, devis, négociation',
            self::Converti => 'Converties',
            self::Perdu => 'Perdues',
        };
    }

    /**
     * @return list<StatutLead>
     */
    public function statuts(): array
    {
        return array_values(array_filter(StatutLead::cases(), fn(StatutLead $s): bool => $s->phase() === $this));
    }

    /** Écrite en entier pour que Tailwind la garde dans la feuille de style. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Nouveau => 'badge badge--nouveau',
            self::EnCours => 'badge badge--contacte',
            self::Avance => 'badge badge--rdv_fixe',
            self::Converti => 'badge badge--gagne',
            self::Perdu => 'badge badge--perdu',
        };
    }
}
