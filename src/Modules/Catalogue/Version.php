<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;

/**
 * Version (finition) d'un modèle. prix null = « prix sur demande ».
 */
final readonly class Version
{
    public function __construct(
        public string $id,
        public string $modeleId,
        public string $nom,
        public ?int $prix,
        public Carburant $carburant,
        public Boite $boite,
        public ?string $motorisation,
        public ?int $puissanceCh,
        public ?int $places,
        public ?string $equipements,
        public int $ordre,
        public bool $actif,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $int = static fn(string $key): ?int => isset($row[$key]) ? (int) $row[$key] : null;

        return new self(
            id: (string) $row['id'],
            modeleId: (string) $row['modele_id'],
            nom: (string) $row['nom'],
            prix: $int('prix'),
            carburant: Carburant::from((string) $row['carburant']),
            boite: Boite::from((string) $row['boite']),
            motorisation: isset($row['motorisation']) ? (string) $row['motorisation'] : null,
            puissanceCh: $int('puissance_ch'),
            places: $int('places'),
            equipements: isset($row['equipements']) ? (string) $row['equipements'] : null,
            ordre: (int) $row['ordre'],
            actif: (bool) $row['actif'],
        );
    }

    /**
     * Équipements : une ligne par équipement, lignes vides ignorées.
     *
     * @return list<string>
     */
    public function equipementsListe(): array
    {
        $lines = preg_split('/\R/u', (string) $this->equipements) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Format renvoyé par l'API des sites.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prix' => $this->prix,
            'carburant' => $this->carburant->value,
            'carburantLabel' => $this->carburant->label(),
            'boite' => $this->boite->value,
            'boiteLabel' => $this->boite->label(),
            'motorisation' => $this->motorisation,
            'puissanceCh' => $this->puissanceCh,
            'places' => $this->places,
            'equipements' => $this->equipementsListe(),
        ];
    }
}
