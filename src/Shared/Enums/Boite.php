<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Boîte de vitesses d'une version (finition) d'un modèle.
 */
enum Boite: string
{
    case Manuelle = 'MANUELLE';
    case Automatique = 'AUTOMATIQUE';

    public function label(): string
    {
        return match ($this) {
            self::Manuelle => 'Manuelle',
            self::Automatique => 'Automatique',
        };
    }
}
