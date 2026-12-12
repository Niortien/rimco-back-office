<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;

/**
 * Modèle du catalogue (Sportage, Haval H6…). Le prix « à partir de » n'est pas stocké :
 * il est calculé par la base (MIN des versions actives) et transporté ici en lecture seule.
 */
final readonly class Modele
{
    public function __construct(
        public string $id,
        public string $marqueId,
        public string $marqueNom,
        public string $marqueSlug,
        public string $slug,
        public string $nom,
        public CategorieVehicule $categorie,
        public ?string $accroche,
        public ?string $description,
        public ?string $imageMediaId,
        public StatutPublication $statut,
        public int $ordre,
        public string $updatedAt,
        public ?int $prixAPartirDe = null,
        public int $nombreVersions = 0,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (string) $row['id'],
            marqueId: (string) $row['marque_id'],
            marqueNom: (string) ($row['marque_nom'] ?? ''),
            marqueSlug: (string) ($row['marque_slug'] ?? ''),
            slug: (string) $row['slug'],
            nom: (string) $row['nom'],
            categorie: CategorieVehicule::from((string) $row['categorie']),
            accroche: isset($row['accroche']) ? (string) $row['accroche'] : null,
            description: isset($row['description']) ? (string) $row['description'] : null,
            imageMediaId: isset($row['image_media_id']) ? (string) $row['image_media_id'] : null,
            statut: StatutPublication::from((string) $row['statut']),
            ordre: (int) $row['ordre'],
            updatedAt: (string) $row['updated_at'],
            prixAPartirDe: isset($row['prix_a_partir_de']) ? (int) $row['prix_a_partir_de'] : null,
            nombreVersions: (int) ($row['nombre_versions'] ?? 0),
        );
    }

    /**
     * Ligne du tableau des modèles (JSON consommé par le tableau TanStack).
     * Les clés triables correspondent à ModeleRepository::ORDER_COLUMNS.
     *
     * @return array<string, mixed>
     */
    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'marque' => $this->marqueNom,
            'categorie' => $this->categorie->value,
            'categorieLabel' => $this->categorie->label(),
            'statut' => $this->statut->value,
            'statutLabel' => $this->statut->label(),
            'versions' => $this->nombreVersions,
            'prix' => $this->prixAPartirDe,
            'prixLabel' => format_prix($this->prixAPartirDe),
            'updatedAt' => $this->updatedAt,
        ];
    }
}
