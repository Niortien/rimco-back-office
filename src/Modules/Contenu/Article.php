<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Shared\Enums\EtatArticle;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use DateTimeImmutable;

/**
 * Article d'un site : actualité, promotion, événement ou conseil.
 * Le corps est du Markdown restreint (Markdown::toHtml() produit le HTML sûr).
 */
final readonly class Article
{
    public function __construct(
        public string $id,
        public string $siteId,
        public TypeArticle $type,
        public string $titre,
        public string $slug,
        public ?string $chapo,
        public ?string $corps,
        public ?string $imageMediaId,
        public StatutPublication $statut,
        public ?string $publieLe,
        public ?string $finLe,
        public ?string $modeleId,
        public string $createdAt,
        public string $updatedAt,
        public string $siteNom = '',
        public ?string $modeleNom = null,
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
            type: TypeArticle::from((string) $row['type']),
            titre: (string) $row['titre'],
            slug: (string) $row['slug'],
            chapo: $nullable('chapo'),
            corps: $nullable('corps'),
            imageMediaId: $nullable('image_media_id'),
            statut: StatutPublication::from((string) $row['statut']),
            publieLe: $nullable('publie_le'),
            finLe: $nullable('fin_le'),
            modeleId: $nullable('modele_id'),
            createdAt: (string) $row['created_at'],
            updatedAt: (string) $row['updated_at'],
            siteNom: (string) ($row['site_nom'] ?? ''),
            modeleNom: $nullable('modele_nom'),
            auteurNom: $nullable('auteur_nom'),
        );
    }

    public function etat(DateTimeImmutable $now): EtatArticle
    {
        return EtatArticle::of($this->statut, $this->publieLe, $this->finLe, $now);
    }

    /**
     * Ligne du tableau des articles (JSON consommé par le tableau TanStack).
     * Les clés triables correspondent à ArticleRepository::ORDER_COLUMNS.
     *
     * @return array<string, mixed>
     */
    public function toListArray(DateTimeImmutable $now): array
    {
        $etat = $this->etat($now);

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'slug' => $this->slug,
            'site' => $this->siteNom,
            'type' => $this->type->value,
            'typeLabel' => $this->type->label(),
            'statut' => $this->statut->value,
            'statutLabel' => $this->statut->label(),
            'etat' => $etat->value,
            'etatLabel' => $etat->label(),
            'publieLe' => $this->publieLe,
            'finLe' => $this->finLe,
            'updatedAt' => $this->updatedAt,
        ];
    }
}
