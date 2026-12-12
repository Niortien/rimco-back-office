<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Shared\Enums\MotifPerte;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;

/**
 * Demande envoyée par un formulaire d'un site (devis, essai, rappel, information, entreprise, SAV, location).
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
        public ?string $assigneId = null,
        public ?string $assigneNom = null,
        public ?string $prochaineAction = null,
        public ?string $prochaineActionLe = null,
        public ?string $dernierContactAt = null,
        public ?MotifPerte $motifPerte = null,
        public ?string $doublonDe = null,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $nullable = static fn(string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null;
        $motif = $nullable('motif_perte');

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
            assigneId: $nullable('assigne_id'),
            assigneNom: $nullable('assigne_nom'),
            prochaineAction: $nullable('prochaine_action'),
            prochaineActionLe: $nullable('prochaine_action_le'),
            dernierContactAt: $nullable('dernier_contact_at'),
            motifPerte: $motif === null ? null : MotifPerte::tryFrom($motif),
            doublonDe: $nullable('doublon_de'),
        );
    }

    public function nomComplet(): string
    {
        return trim($this->prenom . ' ' . $this->nom);
    }

    /** Prochaine action dont l'échéance est passée. */
    public function relanceEnRetard(string $now): bool
    {
        return $this->prochaineActionLe !== null && !$this->statut->isClosed() && $this->prochaineActionLe < $now;
    }

    /**
     * Ligne du tableau des demandes (JSON consommé par le tableau TanStack).
     * Les clés correspondent aux identifiants de colonnes triables de LeadRepository::ORDER_COLUMNS.
     *
     * @return array<string, string|bool>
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
            'phase' => $this->statut->phase()->value,
            'assigne' => $this->assigneNom ?? '',
            'doublon' => $this->doublonDe !== null,
        ];
    }
}
