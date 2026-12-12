<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Raison pour laquelle une demande est perdue. Obligatoire pour passer au statut « Perdu ».
 */
enum MotifPerte: string
{
    case Prix = 'PRIX';
    case Financement = 'FINANCEMENT';
    case Delai = 'DELAI';
    case Concurrent = 'CONCURRENT';
    case Injoignable = 'INJOIGNABLE';
    case ProjetAbandonne = 'PROJET_ABANDONNE';
    case HorsCible = 'HORS_CIBLE';
    case Doublon = 'DOUBLON';
    case Autre = 'AUTRE';
    /** Demandes perdues avant le lot 2 : jamais proposé dans le formulaire. */
    case NonRenseigne = 'NON_RENSEIGNE';

    public function label(): string
    {
        return match ($this) {
            self::Prix => 'Prix trop élevé',
            self::Financement => 'Financement refusé ou impossible',
            self::Delai => 'Délai de livraison',
            self::Concurrent => 'Parti chez un concurrent',
            self::Injoignable => 'Injoignable',
            self::ProjetAbandonne => 'Projet abandonné ou reporté',
            self::HorsCible => 'Hors cible (pas un acheteur)',
            self::Doublon => 'Doublon d\'une autre demande',
            self::Autre => 'Autre',
            self::NonRenseigne => 'Non renseigné',
        };
    }

    /**
     * @return list<self>
     */
    public static function selectable(): array
    {
        $motifs = [];

        foreach (self::cases() as $motif) {
            if ($motif !== self::NonRenseigne) {
                $motifs[] = $motif;
            }
        }

        return $motifs;
    }
}
