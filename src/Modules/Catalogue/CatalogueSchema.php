<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;
use App\Shared\Slug;

final class CatalogueSchema
{
    /** Prix maximal accepté (FCFA) : 999 milliards, garde-fou contre une faute de frappe. */
    public const int PRIX_MAX = 999_999_999_999;

    /**
     * Marque (formulaire administrateur).
     *
     * @return array<string, list<string>>
     */
    public static function marque(): array
    {
        return [
            'nom' => ['required', 'string', 'max:80'],
            // Vide = calculé depuis le nom
            'slug' => ['nullable', 'string', 'max:80', 'regex:' . Slug::PATTERN],
            'logo' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000'],
            'ordre' => ['nullable', 'int', 'min:0', 'max:9999'],
            // Case à cocher précédée d'un champ caché « 0 » : absent = actif (création par la console)
            'actif' => ['nullable', 'bool'],
            // Sites qui affichent la marque (cases à cocher name="sites[]")
            'sites' => ['nullable', 'uuids'],
        ];
    }

    /**
     * Modèle. La marque n'est lue qu'à la création (elle ne change plus ensuite).
     *
     * @return array<string, list<string>>
     */
    public static function modele(): array
    {
        return [
            'marque' => ['required', 'uuid'],
            'nom' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:' . Slug::PATTERN],
            'categorie' => ['required', 'enum:' . CategorieVehicule::class],
            'accroche' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'uuid'],
            'ordre' => ['nullable', 'int', 'min:0', 'max:9999'],
        ];
    }

    /**
     * Version (finition). Le prix est d'abord normalisé (Prix::normaliserSaisie) : « 12 500 000 » est accepté.
     *
     * @return array<string, list<string>>
     */
    public static function version(): array
    {
        return [
            'nom' => ['required', 'string', 'max:120'],
            // Vide = « prix sur demande »
            'prix' => ['nullable', 'int', 'min:0', 'max:' . self::PRIX_MAX],
            'carburant' => ['required', 'enum:' . Carburant::class],
            'boite' => ['required', 'enum:' . Boite::class],
            'motorisation' => ['nullable', 'string', 'max:120'],
            'puissanceCh' => ['nullable', 'int', 'min:1', 'max:2000'],
            'places' => ['nullable', 'int', 'min:1', 'max:60'],
            // Une ligne par équipement
            'equipements' => ['nullable', 'string', 'max:5000'],
            'ordre' => ['nullable', 'int', 'min:0', 'max:9999'],
            'actif' => ['nullable', 'bool'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function changeStatut(): array
    {
        return [
            'statut' => ['required', 'enum:' . StatutPublication::class],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function galerieAjout(): array
    {
        return [
            'medias' => ['required', 'uuids'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function galerieDeplacement(): array
    {
        return [
            'sens' => ['required', 'in:haut,bas'],
        ];
    }

    /**
     * Filtres et tri du tableau des modèles (back-office).
     *
     * @return array<string, list<string>>
     */
    public static function filters(): array
    {
        return [
            'marque' => ['nullable', 'uuid'],
            'statut' => ['nullable', 'enum:' . StatutPublication::class],
            'categorie' => ['nullable', 'enum:' . CategorieVehicule::class],
            'q' => ['nullable', 'string', 'max:100'],
            // Tri : liste blanche, traduite en expression SQL par ModeleRepository (jamais injectée telle quelle)
            'tri' => ['nullable', 'in:' . implode(',', array_keys(ModeleRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }

    /**
     * Filtre de GET /api/v1/marques/{slug}/modeles.
     *
     * @return array<string, list<string>>
     */
    public static function apiModeles(): array
    {
        return [
            'categorie' => ['nullable', 'enum:' . CategorieVehicule::class],
        ];
    }
}
