<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

/**
 * Liste de base des équipements proposés en cases à cocher dans le formulaire d'une version
 * (classe pure : ni base ni horloge, testée dans tests/Unit/Catalogue/EquipementsTest.php).
 *
 * Le stockage ne change pas : la colonne versions.equipements garde une ligne par équipement
 * (l'API et Version::equipementsListe() restent identiques). Les cases cochées et les équipements
 * saisis librement (« Autres ») sont fusionnés ici avant validation.
 */
final class Equipements
{
    /**
     * Équipements de base, par rubrique, dans l'ordre d'affichage.
     *
     * @var array<string, list<string>>
     */
    public const array BASE = [
        'Confort' => [
            'Climatisation manuelle',
            'Climatisation automatique',
            'Climatisation bi-zone',
            'Sièges en cuir',
            'Sièges ventilés',
            'Sièges électriques',
            'Démarrage sans clé',
            'Accès mains libres',
            'Vitres électriques',
        ],
        'Sécurité' => [
            'Airbags frontaux',
            'Airbags latéraux et rideaux',
            'ABS',
            'Contrôle de stabilité (ESP)',
            'Aide au démarrage en côte',
            'Contrôle en descente',
            'Fixations Isofix',
            'Alerte pression des pneus',
            'Alarme antivol',
        ],
        'Aide à la conduite' => [
            'Radar de recul',
            'Radars avant et arrière',
            'Caméra de recul',
            'Caméra 360°',
            'Régulateur de vitesse',
            'Régulateur adaptatif',
            'Freinage d\'urgence',
            'Maintien dans la voie',
            'Alerte angles morts',
            'Phares automatiques',
            'Essuie-glaces auto',
        ],
        'Multimédia' => [
            'Écran tactile',
            'CarPlay / Android Auto',
            'Bluetooth',
            'Navigation GPS',
            'Recharge sans fil',
            'Prises USB',
            'Système audio premium',
        ],
        'Extérieur et 4x4' => [
            'Toit ouvrant',
            'Toit panoramique',
            'Hayon électrique',
            'Jantes alliage',
            'Feux LED',
            'Antibrouillards',
            'Barres de toit',
            'Marchepieds',
            'Attelage',
            'Transmission 4x4',
            'Blocage de différentiel',
        ],
    ];

    /**
     * Fusionne les cases cochées et la saisie libre en une ligne par équipement.
     * - Une case cochée qui ne fait pas partie de la liste de base est ignorée (valeur trafiquée).
     * - Doublons supprimés sans tenir compte de la casse ; ordre : liste de base, puis « Autres » dans l'ordre saisi.
     * - Une chaîne reçue à la place des cases (ancien format) est traitée comme de la saisie libre.
     *
     * @return string|null null si aucun équipement
     */
    public static function fusionner(mixed $coches, mixed $autres): ?string
    {
        $base = self::toutes();
        $choisis = [];

        if (is_array($coches)) {
            $cochees = array_filter($coches, 'is_string');

            foreach ($base as $equipement) {
                if (in_array($equipement, $cochees, true)) {
                    $choisis[] = $equipement;
                }
            }
        } elseif (is_string($coches)) {
            $autres = $coches . "\n" . (is_string($autres) ? $autres : '');
        }

        if (is_string($autres)) {
            foreach (preg_split('/\R/u', $autres) ?: [] as $ligne) {
                $ligne = trim($ligne);

                if ($ligne !== '') {
                    $choisis[] = $ligne;
                }
            }
        }

        $uniques = [];

        foreach ($choisis as $equipement) {
            $uniques[mb_strtolower($equipement)] ??= $equipement;
        }

        return $uniques === [] ? null : implode("\n", $uniques);
    }

    /**
     * Sépare une liste enregistrée en cases à cocher (liste de base) et saisie libre (le reste).
     *
     * @param list<string> $liste
     *
     * @return array{coches: list<string>, autres: list<string>}
     */
    public static function separer(array $liste): array
    {
        $parMinuscule = [];

        foreach (self::toutes() as $equipement) {
            $parMinuscule[mb_strtolower($equipement)] = $equipement;
        }

        $coches = [];
        $autres = [];

        foreach ($liste as $equipement) {
            $base = $parMinuscule[mb_strtolower($equipement)] ?? null;

            if ($base !== null) {
                $coches[] = $base;
            } else {
                $autres[] = $equipement;
            }
        }

        return ['coches' => $coches, 'autres' => $autres];
    }

    /**
     * @return list<string>
     */
    public static function toutes(): array
    {
        return array_merge(...array_values(self::BASE));
    }
}
