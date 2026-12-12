<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use DateTimeImmutable;

/**
 * État RÉEL d'un article à un instant donné, déduit de son statut et de ses dates (jamais stocké) :
 *
 *   BROUILLON / ARCHIVE      → le statut suffit ;
 *   PUBLIE + publie_le futur → PLANIFIE (invisible pour les sites jusqu'à cette date) ;
 *   PUBLIE + fin_le passée   → EXPIRE (promotion ou événement terminé, invisible) ;
 *   PUBLIE sinon             → EN_LIGNE (seul état servi par l'API).
 *
 * Même règle que le filtre SQL de ArticleRepository::VISIBLE (testée dans tests/Unit/Contenu).
 */
enum EtatArticle: string
{
    case Brouillon = 'BROUILLON';
    case Planifie = 'PLANIFIE';
    case EnLigne = 'EN_LIGNE';
    case Expire = 'EXPIRE';
    case Archive = 'ARCHIVE';

    public static function of(StatutPublication $statut, ?string $publieLe, ?string $finLe, DateTimeImmutable $now): self
    {
        if ($statut === StatutPublication::Brouillon) {
            return self::Brouillon;
        }

        if ($statut === StatutPublication::Archive) {
            return self::Archive;
        }

        $instant = $now->format('Y-m-d H:i:s');

        // Dates au format « AAAA-MM-JJ HH:MM:SS » : l'ordre alphabétique est l'ordre chronologique.
        if ($publieLe !== null && $publieLe > $instant) {
            return self::Planifie;
        }

        if ($finLe !== null && $finLe <= $instant) {
            return self::Expire;
        }

        return self::EnLigne;
    }

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Planifie => 'Planifié',
            self::EnLigne => 'En ligne',
            self::Expire => 'Expiré',
            self::Archive => 'Archivé',
        };
    }

    public function isVisible(): bool
    {
        return $this === self::EnLigne;
    }
}
