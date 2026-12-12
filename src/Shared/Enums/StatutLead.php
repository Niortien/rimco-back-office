<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Cycle de vie d'une demande. Les transitions autorisées sont définies ici,
 * à un seul endroit, et vérifiées par LeadService.
 *
 * « Attribuée » n'est jamais choisi à la main : la demande y passe quand un commercial lui est désigné.
 */
enum StatutLead: string
{
    case Nouveau = 'NOUVEAU';
    case Attribue = 'ATTRIBUE';
    case ARappeler = 'A_RAPPELER';
    case Contacte = 'CONTACTE';
    case Qualifie = 'QUALIFIE';
    case EssaiPlanifie = 'ESSAI_PLANIFIE';
    case EssaiRealise = 'ESSAI_REALISE';
    case DevisEnvoye = 'DEVIS_ENVOYE';
    case Negociation = 'NEGOCIATION';
    case Converti = 'CONVERTI';
    case Perdu = 'PERDU';

    /** Anciennes valeurs (avant le lot 2), encore présentes dans l'historique des demandes. */
    private const array LEGACY = ['RDV_FIXE' => 'QUALIFIE', 'GAGNE' => 'CONVERTI'];

    /**
     * Lit une valeur actuelle ou ancienne (historique) ; null si inconnue.
     */
    public static function fromAny(string $value): ?self
    {
        return self::tryFrom(self::LEGACY[$value] ?? $value);
    }

    public function label(): string
    {
        return match ($this) {
            self::Nouveau => 'Nouveau',
            self::Attribue => 'Attribué',
            self::ARappeler => 'À rappeler',
            self::Contacte => 'Contacté',
            self::Qualifie => 'Qualifié',
            self::EssaiPlanifie => 'Essai planifié',
            self::EssaiRealise => 'Essai réalisé',
            self::DevisEnvoye => 'Devis envoyé',
            self::Negociation => 'Négociation',
            self::Converti => 'Converti',
            self::Perdu => 'Perdu',
        };
    }

    /**
     * @return list<self>
     */
    public function nextAllowed(): array
    {
        return match ($this) {
            self::Nouveau, self::Attribue => [self::Contacte, self::ARappeler, self::Perdu],
            self::ARappeler => [self::Contacte, self::Perdu],
            self::Contacte => [self::Qualifie, self::EssaiPlanifie, self::DevisEnvoye, self::ARappeler, self::Perdu],
            self::Qualifie => [self::EssaiPlanifie, self::DevisEnvoye, self::Negociation, self::Converti, self::Perdu],
            self::EssaiPlanifie => [self::EssaiRealise, self::ARappeler, self::Perdu],
            self::EssaiRealise => [self::DevisEnvoye, self::Negociation, self::Converti, self::Perdu],
            self::DevisEnvoye => [self::Negociation, self::Converti, self::Perdu],
            self::Negociation => [self::DevisEnvoye, self::Converti, self::Perdu],
            self::Converti => [],
            self::Perdu => [self::Contacte],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextAllowed(), true);
    }

    public function isClosed(): bool
    {
        return $this === self::Converti || $this === self::Perdu;
    }

    /** Pas encore joint : la demande attend un premier contact. */
    public function awaitsFirstContact(): bool
    {
        return in_array($this, [self::Nouveau, self::Attribue, self::ARappeler], true);
    }

    /** Regroupement en 5 étapes pour les graphiques du tableau de bord. */
    public function phase(): PhaseLead
    {
        return match ($this) {
            self::Nouveau, self::Attribue, self::ARappeler => PhaseLead::Nouveau,
            self::Contacte, self::Qualifie => PhaseLead::EnCours,
            self::EssaiPlanifie, self::EssaiRealise, self::DevisEnvoye, self::Negociation => PhaseLead::Avance,
            self::Converti => PhaseLead::Converti,
            self::Perdu => PhaseLead::Perdu,
        };
    }

    /** Classe CSS complète du badge (couleur de l'étape ; le texte dit toujours le statut). */
    public function badgeClass(): string
    {
        return $this->phase()->badgeClass();
    }
}
