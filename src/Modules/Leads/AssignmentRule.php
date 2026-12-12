<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Shared\Enums\TypeLead;

final readonly class AssignmentRule
{
    public function __construct(
        public string $id,
        public string $siteId,
        public string $siteNom,
        public ?TypeLead $type,
        public ?string $agence,
        public ModeAttribution $mode,
        public ?string $userId,
        public ?string $userNom,
        public int $priorite,
        public bool $actif,
        public ?string $dernierUserId,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (string) $row['id'],
            siteId: (string) $row['site_id'],
            siteNom: (string) ($row['site_nom'] ?? ''),
            type: isset($row['type']) ? TypeLead::tryFrom((string) $row['type']) : null,
            agence: isset($row['agence']) ? (string) $row['agence'] : null,
            mode: ModeAttribution::from((string) $row['mode']),
            userId: isset($row['user_id']) ? (string) $row['user_id'] : null,
            userNom: isset($row['user_nom']) ? (string) $row['user_nom'] : null,
            priorite: (int) $row['priorite'],
            actif: (int) $row['actif'] === 1,
            dernierUserId: isset($row['dernier_user_id']) ? (string) $row['dernier_user_id'] : null,
        );
    }
}
