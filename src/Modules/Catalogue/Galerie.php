<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

/**
 * Ordre de la galerie d'un modèle (classe pure, testée dans tests/Unit/Catalogue).
 */
final class Galerie
{
    /**
     * Échange une image avec sa voisine du dessus (« haut ») ou du dessous (« bas »).
     * Déjà en tête (ou en fin) : la liste est rendue telle quelle. Image absente : null.
     *
     * @param list<string> $ids
     *
     * @return list<string>|null
     */
    public static function deplacer(array $ids, string $id, string $sens): ?array
    {
        $index = array_search($id, $ids, true);

        if ($index === false) {
            return null;
        }

        $target = $sens === 'haut' ? $index - 1 : $index + 1;

        if ($target < 0 || $target >= count($ids)) {
            return $ids;
        }

        $moved = $ids;
        $moved[$index] = $ids[$target];
        $moved[$target] = $ids[$index];

        return array_values($moved);
    }
}
