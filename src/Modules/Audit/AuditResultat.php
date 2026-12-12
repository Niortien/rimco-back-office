<?php

declare(strict_types=1);

namespace App\Modules\Audit;

enum AuditResultat: string
{
    case Succes = 'SUCCES';
    case Echec = 'ECHEC';
    case Refus = 'REFUS';

    public function label(): string
    {
        return match ($this) {
            self::Succes => 'Succès',
            self::Echec => 'Échec',
            self::Refus => 'Refusé',
        };
    }
}
