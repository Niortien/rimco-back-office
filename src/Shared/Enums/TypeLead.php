<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Nature d'une demande reçue d'un site (formulaire).
 */
enum TypeLead: string
{
    case Devis = 'DEVIS';
    case Essai = 'ESSAI';
    case Sav = 'SAV';
    case Location = 'LOCATION';
    case Contact = 'CONTACT';

    public function label(): string
    {
        return match ($this) {
            self::Devis => 'Demande de devis',
            self::Essai => 'Demande d\'essai',
            self::Sav => 'Rendez-vous SAV',
            self::Location => 'Location',
            self::Contact => 'Contact',
        };
    }
}
