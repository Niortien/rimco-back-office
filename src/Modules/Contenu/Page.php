<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Shared\Enums\StatutPublication;

/**
 * Page fixe d'un site (à propos, services, location, mentions légales…). Corps en Markdown restreint.
 */
final readonly class Page
{
    public function __construct(
        public string $id,
        public string $siteId,
        public string $slug,
        public string $titre,
        public ?string $corps,
        public ?string $seoTitre,
        public ?string $metaDescription,
        public ?string $imageMediaId,
        public StatutPublication $statut,
        public int $ordre,
        public string $createdAt,
        public string $updatedAt,
        public string $siteNom = '',
        public ?string $auteurNom = null,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $nullable = static fn(string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null;

        return new self(
            id: (string) $row['id'],
            siteId: (string) $row['site_id'],
            slug: (string) $row['slug'],
            titre: (string) $row['titre'],
            corps: $nullable('corps'),
            seoTitre: $nullable('seo_titre'),
            metaDescription: $nullable('meta_description'),
            imageMediaId: $nullable('image_media_id'),
            statut: StatutPublication::from((string) $row['statut']),
            ordre: (int) $row['ordre'],
            createdAt: (string) $row['created_at'],
            updatedAt: (string) $row['updated_at'],
            siteNom: (string) ($row['site_nom'] ?? ''),
            auteurNom: $nullable('auteur_nom'),
        );
    }

    /**
     * Ligne du tableau des pages. Les clés triables correspondent à PageRepository::ORDER_COLUMNS.
     *
     * @return array<string, mixed>
     */
    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'slug' => $this->slug,
            'site' => $this->siteNom,
            'statut' => $this->statut->value,
            'statutLabel' => $this->statut->label(),
            'ordre' => $this->ordre,
            'updatedAt' => $this->updatedAt,
        ];
    }
}
