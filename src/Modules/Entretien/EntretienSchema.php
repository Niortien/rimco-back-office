<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;

final class EntretienSchema
{
    /** Champ piège invisible du formulaire « Prendre rendez-vous » des sites (comme les demandes). */
    public const string HONEYPOT = 'website';

    /** « 09:30 » (champ <input type="time"> ; secondes acceptées puis retirées). */
    public const string HEURE_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    /** Immatriculation : lettres, chiffres, espaces et tirets (« 1234 AB 01 », « AB-123-CD », « WW 4521 »). */
    public const string IMMATRICULATION_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 \-]{1,18}[A-Za-z0-9]$/';

    /** Montant en FCFA saisi avec ou sans séparateurs de milliers : « 125000 », « 125 000 », « 125.000 ». */
    public const string MONTANT_PATTERN = '/^\d[\d \x{00A0}\x{202F}.]{0,18}$/u';

    /** Durées proposées pour un créneau confirmé (minutes). */
    public const array DUREES = [30, 45, 60, 90, 120, 180, 240, 480];

    /** Montant facturé maximum accepté (FCFA). */
    public const int MONTANT_MAX = 1_000_000_000;

    /** Une date souhaitée par un site ne peut pas dépasser cet horizon (jours). */
    public const int HORIZON_JOURS = 365;

    /**
     * Rendez-vous saisi dans le back-office (création et modification). Le site n'est lu qu'à la création.
     *
     * @return array<string, list<string>>
     */
    public static function rendezVous(): array
    {
        return [
            'site' => ['required', 'uuid'],
            'type' => ['required', 'enum:' . TypeIntervention::class],
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['required', 'string', 'max:80'],
            'telephone' => ['required', 'phone', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'vehicule' => ['nullable', 'string', 'max:120'],
            'modele' => ['nullable', 'uuid'],
            'immatriculation' => ['nullable', 'string', 'max:20', 'regex:' . self::IMMATRICULATION_PATTERN],
            'kilometrage' => ['nullable', 'int', 'min:0', 'max:2000000'],
            'annee' => ['nullable', 'int', 'min:1950', 'max:2100'],
            'dateSouhaitee' => ['nullable', 'date'],
            'heureSouhaitee' => ['nullable', 'string', 'regex:' . self::HEURE_PATTERN],
            // <input type="datetime-local"> : créneau donné par l'atelier
            'debutConfirme' => ['nullable', 'datetime'],
            'dureeMinutes' => ['nullable', 'int', 'in:' . implode(',', self::DUREES)],
            'agence' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assigne' => ['nullable', 'uuid'],
            'compteRendu' => ['nullable', 'string', 'max:4000'],
            'montantFacture' => ['nullable', 'string', 'regex:' . self::MONTANT_PATTERN],
            // Case « le client accepte… » (création) ; demande d'origine (création depuis une demande SAV)
            'consentement' => ['nullable', 'bool'],
            'lead' => ['nullable', 'uuid'],
            // Note ajoutée à l'historique et changement de statut demandé par un bouton de l'en-tête
            'note' => ['nullable', 'string', 'max:500'],
            'transition' => ['nullable', 'enum:' . StatutRendezVous::class],
        ];
    }

    /**
     * Rendez-vous reçu du formulaire « Prendre rendez-vous » d'un site (POST /api/v1/rendez-vous).
     *
     * @return array<string, list<string>>
     */
    public static function api(): array
    {
        return [
            'type' => ['required', 'enum:' . TypeIntervention::class],
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['required', 'string', 'max:80'],
            'telephone' => ['required', 'phone', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'vehicule' => ['nullable', 'string', 'max:120'],
            'immatriculation' => ['nullable', 'string', 'max:20', 'regex:' . self::IMMATRICULATION_PATTERN],
            'kilometrage' => ['nullable', 'int', 'min:0', 'max:2000000'],
            'annee' => ['nullable', 'int', 'min:1950', 'max:2100'],
            'dateSouhaitee' => ['required', 'date'],
            'heureSouhaitee' => ['nullable', 'string', 'regex:' . self::HEURE_PATTERN],
            'agence' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:2000'],
            'consentement' => ['required', 'bool'],
        ];
    }

    /**
     * Filtres et tri de la liste du back-office.
     *
     * @return array<string, list<string>>
     */
    public static function filters(): array
    {
        return [
            'site' => ['nullable', 'uuid'],
            'statut' => ['nullable', 'enum:' . StatutRendezVous::class],
            'type' => ['nullable', 'enum:' . TypeIntervention::class],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:' . implode(',', array_keys(RendezVousRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * « 125 000 » → 125000 ; null si vide. La forme a déjà été vérifiée par MONTANT_PATTERN.
     */
    public static function montant(?string $saisie): ?int
    {
        if ($saisie === null) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $saisie);

        return $digits === '' ? null : (int) $digits;
    }

    /**
     * « 1234 ab-01 » → « 1234 AB-01 » : majuscules, espaces simples.
     */
    public static function immatriculation(?string $saisie): ?string
    {
        if ($saisie === null) {
            return null;
        }

        return mb_strtoupper((string) preg_replace('/\s+/', ' ', trim($saisie)));
    }
}
