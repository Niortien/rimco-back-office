<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Nature d'un rendez-vous d'atelier (module Entretien). Proposée aux sites par GET /api/v1/entretien/types.
 */
enum TypeIntervention: string
{
    case Revision = 'REVISION';
    case Vidange = 'VIDANGE';
    case Diagnostic = 'DIAGNOSTIC';
    case Freinage = 'FREINAGE';
    case Pneus = 'PNEUS';
    case Climatisation = 'CLIMATISATION';
    case Carrosserie = 'CARROSSERIE';
    case Garantie = 'GARANTIE';
    case Rappel = 'RAPPEL';
    case Autre = 'AUTRE';

    public function label(): string
    {
        return match ($this) {
            self::Revision => 'Révision',
            self::Vidange => 'Vidange',
            self::Diagnostic => 'Diagnostic',
            self::Freinage => 'Freinage',
            self::Pneus => 'Pneus et géométrie',
            self::Climatisation => 'Climatisation',
            self::Carrosserie => 'Carrosserie',
            self::Garantie => 'Garantie',
            self::Rappel => 'Rappel constructeur',
            self::Autre => 'Autre',
        };
    }

    /**
     * Durée d'atelier habituelle (minutes) : proposée par défaut quand le créneau est confirmé sans durée.
     */
    public function dureeEstimee(): int
    {
        return match ($this) {
            self::Vidange, self::Pneus => 60,
            self::Diagnostic, self::Climatisation, self::Rappel, self::Autre => 90,
            self::Revision, self::Freinage, self::Garantie => 120,
            self::Carrosserie => 480,
        };
    }
}
