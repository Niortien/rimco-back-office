<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Shared\Enums\StatutLead;

enum ResultatContact: string
{
    case Joint = 'JOINT';
    case Injoignable = 'INJOIGNABLE';
    case MessageLaisse = 'MESSAGE_LAISSE';
    case Rappeler = 'RAPPELER';

    public function label(): string
    {
        return match ($this) {
            self::Joint => 'Client joint',
            self::Injoignable => 'Injoignable',
            self::MessageLaisse => 'Message laissé',
            self::Rappeler => 'À rappeler (à sa demande)',
        };
    }

    /**
     * Statut que prend une demande pas encore jointe après cette tentative (null : inchangé).
     * Une demande déjà en cours de traitement ne recule jamais.
     */
    public function statutApres(StatutLead $actuel): ?StatutLead
    {
        if (!$actuel->awaitsFirstContact()) {
            return null;
        }

        $cible = $this === self::Joint ? StatutLead::Contacte : StatutLead::ARappeler;

        return $cible === $actuel ? null : $cible;
    }
}
