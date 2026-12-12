<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Nature d'une demande reçue d'un site (formulaire).
 * SAV et LOCATION restent acceptés : des formulaires existants les envoient.
 */
enum TypeLead: string
{
    case Devis = 'DEVIS';
    case Essai = 'ESSAI';
    case Rappel = 'RAPPEL';
    case Contact = 'CONTACT';
    case B2b = 'B2B';
    case Sav = 'SAV';
    case Location = 'LOCATION';

    public function label(): string
    {
        return match ($this) {
            self::Devis => 'Demande de devis',
            self::Essai => 'Demande d\'essai',
            self::Rappel => 'Demande de rappel',
            self::Contact => 'Demande d\'information',
            self::B2b => 'Entreprise / flotte',
            self::Sav => 'Rendez-vous SAV',
            self::Location => 'Location',
        };
    }
}
