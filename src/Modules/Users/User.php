<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Shared\Enums\Permission;
use App\Shared\Enums\Role;

/**
 * Membre d'une équipe Rimco connecté au back-office.
 */
final readonly class User
{
    /**
     * @param list<string> $siteIds    sites attribués (ignorés pour un Super Admin)
     * @param bool         $mfaEnabled double authentification (TOTP) activée sur le compte
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $nom,
        public Role $role,
        public array $siteIds,
        public bool $mfaEnabled = false,
    ) {}

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $siteIds
     */
    public static function fromRow(array $row, array $siteIds): self
    {
        return new self(
            id: (string) $row['id'],
            email: (string) $row['email'],
            nom: (string) $row['nom'],
            role: Role::from((string) $row['role']),
            siteIds: $siteIds,
            mfaEnabled: ($row['mfa_enabled_at'] ?? null) !== null,
        );
    }

    public function can(Permission $permission): bool
    {
        return $this->role->allows($permission);
    }

    /** Le rôle exige la double authentification et elle n'est pas encore configurée. */
    public function mustSetUpMfa(): bool
    {
        return $this->role->requiresMfa() && !$this->mfaEnabled;
    }

    /**
     * Sites visibles par l'utilisateur : null signifie « tous ».
     *
     * @return list<string>|null
     */
    public function visibleSiteIds(): ?array
    {
        return $this->role->seesAllSites() ? null : $this->siteIds;
    }

    public function canAccessSite(?string $siteId): bool
    {
        if ($this->role->seesAllSites()) {
            return true;
        }

        return $siteId !== null && in_array($siteId, $this->siteIds, true);
    }
}
