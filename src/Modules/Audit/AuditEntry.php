<?php

declare(strict_types=1);

namespace App\Modules\Audit;

final readonly class AuditEntry
{
    /**
     * @param array<string, mixed> $contexte
     */
    public function __construct(
        public string $id,
        public ?string $userId,
        public ?string $userNom,
        public ?AuditAction $action,
        public string $actionValue,
        public ?string $ressourceType,
        public ?string $ressourceId,
        public AuditResultat $resultat,
        public ?string $ip,
        public array $contexte,
        public string $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $contexte = is_string($row['contexte'] ?? null) ? json_decode($row['contexte'], true) : null;

        return new self(
            id: (string) $row['id'],
            userId: isset($row['user_id']) ? (string) $row['user_id'] : null,
            userNom: isset($row['user_nom']) ? (string) $row['user_nom'] : null,
            action: AuditAction::tryFrom((string) $row['action']),
            actionValue: (string) $row['action'],
            ressourceType: isset($row['ressource_type']) ? (string) $row['ressource_type'] : null,
            ressourceId: isset($row['ressource_id']) ? (string) $row['ressource_id'] : null,
            resultat: AuditResultat::tryFrom((string) $row['resultat']) ?? AuditResultat::Echec,
            ip: isset($row['ip']) ? (string) $row['ip'] : null,
            contexte: is_array($contexte) ? $contexte : [],
            createdAt: (string) $row['created_at'],
        );
    }
}
