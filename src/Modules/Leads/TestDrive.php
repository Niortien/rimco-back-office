<?php

declare(strict_types=1);

namespace App\Modules\Leads;

final readonly class TestDrive
{
    public function __construct(
        public string $leadId,
        public string $siteId,
        public ?string $modele,
        public ?string $dateSouhaitee,
        public ?string $datePrevue,
        public StatutEssai $statut,
        public ?string $confirmePar,
        public ?string $confirmeAt,
        public ?string $note,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $nullable = static fn(string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null;

        return new self(
            leadId: (string) $row['lead_id'],
            siteId: (string) $row['site_id'],
            modele: $nullable('modele'),
            dateSouhaitee: $nullable('date_souhaitee'),
            datePrevue: $nullable('date_prevue'),
            statut: StatutEssai::from((string) $row['statut']),
            confirmePar: $nullable('confirme_par_nom'),
            confirmeAt: $nullable('confirme_at'),
            note: $nullable('note'),
        );
    }
}
