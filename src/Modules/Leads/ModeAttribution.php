<?php

declare(strict_types=1);

namespace App\Modules\Leads;

enum ModeAttribution: string
{
    /** Toujours le même commercial. */
    case Fixe = 'FIXE';
    /** Chacun son tour parmi les commerciaux actifs du site. */
    case Tourniquet = 'TOURNIQUET';

    public function label(): string
    {
        return match ($this) {
            self::Fixe => 'Un commercial désigné',
            self::Tourniquet => 'Chacun son tour (commerciaux du site)',
        };
    }
}
