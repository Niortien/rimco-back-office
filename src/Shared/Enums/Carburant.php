<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Énergie d'une version (finition) d'un modèle.
 */
enum Carburant: string
{
    case Essence = 'ESSENCE';
    case Diesel = 'DIESEL';
    case Hybride = 'HYBRIDE';
    case Electrique = 'ELECTRIQUE';

    public function label(): string
    {
        return match ($this) {
            self::Essence => 'Essence',
            self::Diesel => 'Diesel',
            self::Hybride => 'Hybride',
            self::Electrique => 'Électrique',
        };
    }
}
