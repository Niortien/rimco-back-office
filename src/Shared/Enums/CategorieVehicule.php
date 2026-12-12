<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Catégorie d'un modèle du catalogue (filtre des sites et du back-office).
 */
enum CategorieVehicule: string
{
    case Citadine = 'CITADINE';
    case Berline = 'BERLINE';
    case Suv = 'SUV';
    case Monospace = 'MONOSPACE';
    case Pickup = 'PICKUP';
    case Utilitaire = 'UTILITAIRE';

    public function label(): string
    {
        return match ($this) {
            self::Citadine => 'Citadine',
            self::Berline => 'Berline',
            self::Suv => 'SUV',
            self::Monospace => 'Monospace',
            self::Pickup => 'Pick-up',
            self::Utilitaire => 'Utilitaire',
        };
    }
}
