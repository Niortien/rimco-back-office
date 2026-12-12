<?php

declare(strict_types=1);

namespace App\Modules\Sites;

/**
 * Un site public (rimco-motors.com, kia-ci.com…) autorisé à utiliser l'API.
 */
final readonly class Site
{
    public function __construct(
        public string $id,
        public string $code,
        public string $nom,
        public string $domaine,
        public bool $actif,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (string) $row['id'],
            code: (string) $row['code'],
            nom: (string) $row['nom'],
            domaine: (string) $row['domaine'],
            actif: (bool) $row['actif'],
        );
    }

    /**
     * @return array{code: string, nom: string, domaine: string}
     */
    public function toPublicArray(): array
    {
        return ['code' => $this->code, 'nom' => $this->nom, 'domaine' => $this->domaine];
    }
}
