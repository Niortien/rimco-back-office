<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Shared\Uuid;

final class MediaSchema
{
    /**
     * @return array<string, list<string>>
     */
    public static function upload(): array
    {
        return [
            // Texte alternatif : accessibilité et référencement Google Images
            'alt' => ['nullable', 'string', 'max:200'],
            // Vide = image partagée par tous les sites (réservé aux administrateurs)
            'site' => ['nullable', 'uuid'],
        ];
    }

    /**
     * Filtres et tri du tableau de la médiathèque.
     *
     * @return array<string, list<string>>
     */
    public static function filters(): array
    {
        return [
            // Identifiant de site, ou « partage » pour les images communes à tous les sites
            'site' => ['nullable', 'string', 'regex:/^(' . MediaRepository::SHARED . '|' . Uuid::ROUTE . ')$/'],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:' . implode(',', array_keys(MediaRepository::ORDER_COLUMNS))],
            'ordre' => ['nullable', 'in:asc,desc'],
        ];
    }
}
