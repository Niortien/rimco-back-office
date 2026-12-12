<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Shared\Enums\MotifPerte;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;

final class LeadSchema
{
    /** Champ piège invisible : un humain le laisse vide, un robot le remplit. */
    public const string HONEYPOT = 'website';

    /**
     * Demande reçue d'un site via l'API.
     *
     * @return array<string, list<string>>
     */
    public static function create(): array
    {
        return [
            'type' => ['required', 'enum:' . TypeLead::class],
            'prenom' => ['required', 'string', 'max:80'],
            'nom' => ['required', 'string', 'max:80'],
            'telephone' => ['required', 'phone', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'modele' => ['nullable', 'string', 'max:120'],
            'agence' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:2000'],
            'dateSouhaitee' => ['nullable', 'date'],
            'utmSource' => ['nullable', 'string', 'max:100'],
            'utmMedium' => ['nullable', 'string', 'max:100'],
            'utmCampaign' => ['nullable', 'string', 'max:100'],
            'consentement' => ['required', 'bool'],
        ];
    }

    /**
     * Filtres de la liste du back-office.
     *
     * @return array<string, list<string>>
     */
    public static function filters(): array
    {
        return [
            'statut' => ['nullable', 'enum:' . StatutLead::class],
            'type' => ['nullable', 'enum:' . TypeLead::class],
            'site' => ['nullable', 'uuid'],
            // « aucun » : demandes sans commercial ; sinon identifiant du commercial
            'assigne' => ['nullable', 'regex:/^(aucun|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})$/'],
            'relance' => ['nullable', 'in:retard'],
            'q' => ['nullable', 'string', 'max:100'],
            // Tri : liste blanche, traduite en colonne SQL par LeadRepository (jamais injectée telle quelle)
            'tri' => ['nullable', 'in:' . implode(',', array_keys(LeadRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function changeStatut(): array
    {
        return [
            'statut' => ['required', 'enum:' . StatutLead::class],
            'note' => ['nullable', 'string', 'max:1000'],
            // Obligatoire pour « Perdu » (vérifié par LeadService)
            'motif' => ['nullable', 'enum:' . MotifPerte::class],
        ];
    }

    /**
     * Tentative de contact, et prochaine action prévue.
     *
     * @return array<string, list<string>>
     */
    public static function activity(): array
    {
        return [
            'canal' => ['required', 'enum:' . CanalContact::class],
            'resultat' => ['required', 'enum:' . ResultatContact::class],
            'note' => ['nullable', 'string', 'max:1000'],
            'prochaineAction' => ['nullable', 'string', 'max:160'],
            'prochaineActionLe' => ['nullable', 'datetime'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function testDrive(): array
    {
        return [
            'statut' => ['required', 'enum:' . StatutEssai::class],
            'datePrevue' => ['nullable', 'datetime'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function assign(): array
    {
        return [
            // Vide : retirer l'attribution
            'commercial' => ['nullable', 'uuid'],
        ];
    }
}
