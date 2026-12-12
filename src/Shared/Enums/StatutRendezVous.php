<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Cycle de vie d'un rendez-vous d'atelier. Les transitions autorisées sont définies ici, à un seul endroit,
 * et vérifiées par EntretienService :
 *
 *   DEMANDE → CONFIRME → EN_ATELIER → TERMINE → RESTITUE
 *   DEMANDE, CONFIRME → ANNULE        (avant l'atelier seulement)
 *   CONFIRME → ABSENT                 (le client ne s'est pas présenté : il faut un créneau confirmé pour être absent)
 *   ANNULE, ABSENT → DEMANDE          (rouvrir pour reprogrammer)
 *   TERMINE → EN_ATELIER              (reprise : contrôle final non concluant)
 */
enum StatutRendezVous: string
{
    case Demande = 'DEMANDE';
    case Confirme = 'CONFIRME';
    case EnAtelier = 'EN_ATELIER';
    case Termine = 'TERMINE';
    case Restitue = 'RESTITUE';
    case Annule = 'ANNULE';
    case Absent = 'ABSENT';

    public function label(): string
    {
        return match ($this) {
            self::Demande => 'Demande',
            self::Confirme => 'Confirmé',
            self::EnAtelier => 'En atelier',
            self::Termine => 'Terminé',
            self::Restitue => 'Restitué',
            self::Annule => 'Annulé',
            self::Absent => 'Client absent',
        };
    }

    /**
     * Libellé du bouton qui mène À ce statut.
     */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Demande => 'Rouvrir',
            self::Confirme => 'Confirmer',
            self::EnAtelier => 'Mettre en atelier',
            self::Termine => 'Terminer',
            self::Restitue => 'Restituer',
            self::Annule => 'Annuler le RDV',
            self::Absent => 'Client absent',
        };
    }

    /**
     * @return list<self>
     */
    public function nextAllowed(): array
    {
        return match ($this) {
            self::Demande => [self::Confirme, self::Annule],
            self::Confirme => [self::EnAtelier, self::Absent, self::Annule],
            self::EnAtelier => [self::Termine],
            self::Termine => [self::Restitue, self::EnAtelier],
            self::Restitue => [],
            self::Annule, self::Absent => [self::Demande],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextAllowed(), true);
    }

    /**
     * Le véhicule n'est pas encore entré à l'atelier (annulation possible).
     */
    public function isAvantAtelier(): bool
    {
        return $this === self::Demande || $this === self::Confirme;
    }

    /**
     * Rendez-vous clos (aucune action d'atelier attendue).
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Restitue, self::Annule, self::Absent], true);
    }
}
