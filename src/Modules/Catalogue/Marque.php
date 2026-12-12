<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

/**
 * Marque du catalogue (Kia, Haval, Great Wall…), affichée par un ou plusieurs sites.
 */
final readonly class Marque
{
    /**
     * @param list<string> $siteIds sites qui affichent cette marque (table site_marques)
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $nom,
        public ?string $logoMediaId,
        public ?string $description,
        public int $ordre,
        public bool $actif,
        public array $siteIds = [],
        public int $nombreModeles = 0,
        public int $nombrePublies = 0,
    ) {}

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $siteIds
     */
    public static function fromRow(array $row, array $siteIds = []): self
    {
        return new self(
            id: (string) $row['id'],
            slug: (string) $row['slug'],
            nom: (string) $row['nom'],
            logoMediaId: isset($row['logo_media_id']) ? (string) $row['logo_media_id'] : null,
            description: isset($row['description']) ? (string) $row['description'] : null,
            ordre: (int) $row['ordre'],
            actif: (bool) $row['actif'],
            siteIds: $siteIds,
            nombreModeles: (int) ($row['nombre_modeles'] ?? 0),
            nombrePublies: (int) ($row['nombre_publies'] ?? 0),
        );
    }
}
