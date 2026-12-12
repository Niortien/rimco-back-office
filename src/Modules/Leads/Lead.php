<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;

/**
 * Demande envoyée par un formulaire d'un site (devis, essai, SAV, location, contact).
 */
final readonly class Lead
{
    public function __construct(
        public string $id,
        public string $siteId,
        public string $siteNom,
        public TypeLead $type,
        public StatutLead $statut,
        public string $prenom,
        public string $nom,
        public string $telephone,
        public ?string $email,
        public ?string $modele,
        public ?string $agence,
        public ?string $message,
        public ?string $dateSouhaitee,
        public ?string $utmSource,
        public ?string $utmMedium,
        public ?string $utmCampaign,
        public string $createdAt,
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
            siteNom: (string) $row['site_nom'],
            type: TypeLead::from((string) $row['type']),
            statut: StatutLead::from((string) $row['statut']),
            prenom: (string) $row['prenom'],
            nom: (string) $row['nom'],
            telephone: (string) $row['telephone'],
            email: $nullable('email'),
            modele: $nullable('modele'),
            agence: $nullable('agence'),
            message: $nullable('message'),
            dateSouhaitee: $nullable('date_souhaitee'),
            utmSource: $nullable('utm_source'),
            utmMedium: $nullable('utm_medium'),
            utmCampaign: $nullable('utm_campaign'),
            createdAt: (string) $row['created_at'],
        );
    }

    public function nomComplet(): string
    {
        return trim($this->prenom . ' ' . $this->nom);
    }

    /**
     * Ligne du tableau des demandes (JSON consommé par le tableau TanStack).
     * Les clés correspondent aux identifiants de colonnes triables de LeadRepository::ORDER_COLUMNS.
     *
     * @return array<string, string>
     */
    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'createdAt' => $this->createdAt,
            'client' => $this->nomComplet(),
            'telephone' => $this->telephone,
            'type' => $this->type->value,
            'typeLabel' => $this->type->label(),
            'site' => $this->siteNom,
            'statut' => $this->statut->value,
            'statutLabel' => $this->statut->label(),
        ];
    }
}
