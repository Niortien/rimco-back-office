<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;

/**
 * Rendez-vous d'atelier (entretien, réparation, garantie…) d'un client, sur un site.
 */
final readonly class RendezVous
{
    public function __construct(
        public string $id,
        public string $siteId,
        public string $siteNom,
        public StatutRendezVous $statut,
        public TypeIntervention $type,
        public string $prenom,
        public string $nom,
        public string $telephone,
        public ?string $email,
        public ?string $vehicule,
        public ?string $modeleId,
        public ?string $modeleNom,
        public ?string $immatriculation,
        public ?int $kilometrage,
        public ?int $annee,
        public ?string $dateSouhaitee,
        public ?string $heureSouhaitee,
        public ?string $debutConfirme,
        public ?int $dureeMinutes,
        public ?string $agence,
        public ?string $description,
        public ?string $assigneId,
        public ?string $assigneNom,
        public ?string $compteRendu,
        public ?int $montantFacture,
        public ?string $leadId,
        public string $consentementAt,
        public string $createdAt,
        public string $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $string = static fn(string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null;
        $int = static fn(string $key): ?int => isset($row[$key]) ? (int) $row[$key] : null;

        return new self(
            id: (string) $row['id'],
            siteId: (string) $row['site_id'],
            siteNom: (string) ($row['site_nom'] ?? ''),
            statut: StatutRendezVous::from((string) $row['statut']),
            type: TypeIntervention::from((string) $row['type_intervention']),
            prenom: (string) $row['prenom'],
            nom: (string) $row['nom'],
            telephone: (string) $row['telephone'],
            email: $string('email'),
            vehicule: $string('vehicule'),
            modeleId: $string('modele_id'),
            modeleNom: $string('modele_nom'),
            immatriculation: $string('immatriculation'),
            kilometrage: $int('kilometrage'),
            annee: $int('annee'),
            dateSouhaitee: $string('date_souhaitee'),
            heureSouhaitee: $string('heure_souhaitee'),
            debutConfirme: $string('debut_confirme'),
            dureeMinutes: $int('duree_minutes'),
            agence: $string('agence'),
            description: $string('description'),
            assigneId: $string('assigne_id'),
            assigneNom: $string('assigne_nom'),
            compteRendu: $string('compte_rendu'),
            montantFacture: $int('montant_facture'),
            leadId: $string('lead_id'),
            consentementAt: (string) $row['consentement_at'],
            createdAt: (string) $row['created_at'],
            updatedAt: (string) $row['updated_at'],
        );
    }

    public function nomComplet(): string
    {
        return trim($this->prenom . ' ' . $this->nom);
    }

    /**
     * Véhicule affiché : texte saisi, sinon modèle du catalogue.
     */
    public function vehiculeLabel(): ?string
    {
        return $this->vehicule ?? $this->modeleNom;
    }

    /**
     * Jour du rendez-vous dans le planning : celui du créneau confirmé, sinon la date souhaitée (AAAA-MM-JJ).
     */
    public function jour(): ?string
    {
        return $this->debutConfirme !== null ? substr($this->debutConfirme, 0, 10) : $this->dateSouhaitee;
    }

    /**
     * Heure affichée (HH:MM) : celle du créneau confirmé, sinon l'heure souhaitée (peut être absente).
     */
    public function heure(): ?string
    {
        return $this->debutConfirme !== null ? substr($this->debutConfirme, 11, 5) : $this->heureSouhaitee;
    }

    public function isConfirmeOuPlus(): bool
    {
        return $this->debutConfirme !== null;
    }

    /**
     * Ligne du tableau (JSON consommé par le tableau TanStack). Les clés des colonnes triables correspondent
     * à RendezVousRepository::ORDER_COLUMNS.
     *
     * @return array<string, string|null>
     */
    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'creneau' => $this->jour(),
            'heure' => $this->heure(),
            'confirme' => $this->debutConfirme !== null ? '1' : '0',
            'client' => $this->nomComplet(),
            'telephone' => $this->telephone,
            'vehicule' => $this->vehiculeLabel(),
            'immatriculation' => $this->immatriculation,
            'type' => $this->type->value,
            'typeLabel' => $this->type->label(),
            'site' => $this->siteNom,
            'statut' => $this->statut->value,
            'statutLabel' => $this->statut->label(),
            'assigne' => $this->assigneNom,
            'createdAt' => $this->createdAt,
        ];
    }
}
