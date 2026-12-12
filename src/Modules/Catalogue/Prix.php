<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

/**
 * Calculs de prix du catalogue (classe pure : ni base ni horloge, testée dans tests/Unit/Catalogue).
 */
final class Prix
{
    /**
     * Prix « à partir de » d'un modèle : le plus bas des versions ACTIVES qui ont un prix.
     * null si aucune version active n'a de prix (« prix sur demande »).
     * Même règle que la requête SQL de ModeleRepository (MIN(prix) WHERE actif = 1) : MIN ignore les NULL.
     *
     * @param iterable<Version> $versions
     */
    public static function aPartirDe(iterable $versions): ?int
    {
        $min = null;

        foreach ($versions as $version) {
            if ($version->actif && $version->prix !== null && ($min === null || $version->prix < $min)) {
                $min = $version->prix;
            }
        }

        return $min;
    }

    /**
     * Saisie d'un prix dans un formulaire : « 12 500 000 », « 12.500.000 » ou « 12500000 FCFA » → « 12500000 ».
     * Les autres caractères sont conservés : la validation (CatalogueSchema) refusera alors la valeur.
     */
    public static function normaliserSaisie(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return preg_replace('/(f\s*cfa|xof|[\s.\x{00A0}\x{202F}])/iu', '', $value) ?? $value;
    }
}
