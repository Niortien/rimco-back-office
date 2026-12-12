<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Cycle de vie d'une demande. Les transitions autorisées sont définies ici,
 * à un seul endroit, et vérifiées par LeadService.
 */
enum StatutLead: string
{
    case Nouveau = 'NOUVEAU';
    case Contacte = 'CONTACTE';
    case RdvFixe = 'RDV_FIXE';
    case Gagne = 'GAGNE';
    case Perdu = 'PERDU';

    public function label(): string
    {
        return match ($this) {
            self::Nouveau => 'Nouveau',
            self::Contacte => 'Contacté',
            self::RdvFixe => 'Rendez-vous fixé',
            self::Gagne => 'Gagné',
            self::Perdu => 'Perdu',
        };
    }

    /**
     * @return list<self>
     */
    public function nextAllowed(): array
    {
        return match ($this) {
            self::Nouveau => [self::Contacte, self::Perdu],
            self::Contacte => [self::RdvFixe, self::Gagne, self::Perdu],
            self::RdvFixe => [self::Gagne, self::Perdu, self::Contacte],
            self::Gagne => [],
            self::Perdu => [self::Contacte],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextAllowed(), true);
    }

    public function isClosed(): bool
    {
        return $this === self::Gagne || $this === self::Perdu;
    }
}
