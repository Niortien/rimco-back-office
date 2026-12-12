<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Nature d'un article (module Contenu) : filtre des sites (?type=PROMOTION) et du back-office.
 */
enum TypeArticle: string
{
    case Actualite = 'ACTUALITE';
    case Promotion = 'PROMOTION';
    case Evenement = 'EVENEMENT';
    case Conseil = 'CONSEIL';

    public function label(): string
    {
        return match ($this) {
            self::Actualite => 'Actualité',
            self::Promotion => 'Promotion',
            self::Evenement => 'Événement',
            self::Conseil => 'Conseil',
        };
    }
}
