<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Cycle de publication d'un modèle du catalogue. Seuls les modèles PUBLIE sont servis aux sites.
 * Les transitions autorisées sont définies ici, à un seul endroit, et vérifiées par CatalogueService.
 */
enum StatutPublication: string
{
    case Brouillon = 'BROUILLON';
    case Publie = 'PUBLIE';
    case Archive = 'ARCHIVE';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Publie => 'Publié',
            self::Archive => 'Archivé',
        };
    }

    /**
     * Libellé du bouton qui mène à ce statut.
     */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Brouillon => 'Repasser en brouillon',
            self::Publie => 'Publier',
            self::Archive => 'Archiver',
        };
    }

    /**
     * @return list<self>
     */
    public function nextAllowed(): array
    {
        return match ($this) {
            self::Brouillon => [self::Publie, self::Archive],
            self::Publie => [self::Brouillon, self::Archive],
            self::Archive => [self::Brouillon],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextAllowed(), true);
    }

    /**
     * Suppression physique : seulement un brouillon (jamais vu par un site). Un modèle publié s'archive.
     */
    public function canBeDeleted(): bool
    {
        return $this === self::Brouillon;
    }
}
