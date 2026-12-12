<?php

declare(strict_types=1);

namespace App\Modules\Leads;

/**
 * Essai routier. Une demande arrive toujours « à confirmer » : seul un utilisateur peut la confirmer.
 */
enum StatutEssai: string
{
    case AConfirmer = 'A_CONFIRMER';
    case Confirme = 'CONFIRME';
    case Realise = 'REALISE';
    case Absent = 'ABSENT';
    case Annule = 'ANNULE';

    public function label(): string
    {
        return match ($this) {
            self::AConfirmer => 'À confirmer',
            self::Confirme => 'Confirmé',
            self::Realise => 'Réalisé',
            self::Absent => 'Client absent',
            self::Annule => 'Annulé',
        };
    }

    /**
     * @return list<self>
     */
    public function nextAllowed(): array
    {
        return match ($this) {
            self::AConfirmer => [self::Confirme, self::Annule],
            self::Confirme => [self::Realise, self::Absent, self::Annule, self::Confirme],
            self::Absent, self::Annule => [self::Confirme],
            self::Realise => [],
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::AConfirmer => 'badge badge--demande',
            self::Confirme => 'badge badge--confirme',
            self::Realise => 'badge badge--termine',
            self::Absent => 'badge badge--absent',
            self::Annule => 'badge badge--annule',
        };
    }
}
