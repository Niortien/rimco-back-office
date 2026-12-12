<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Shared\Enums\Role;

/**
 * Ligne de la liste « Utilisateurs » (écran Super Admin). Aucun secret : ni mot de passe, ni secret MFA.
 */
final readonly class UserSummary
{
    /**
     * @param list<string> $siteIds
     * @param list<string> $siteNoms
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $nom,
        public Role $role,
        public bool $actif,
        public bool $invitationEnAttente,
        public bool $mfaEnabled,
        public ?string $lastLoginAt,
        public string $createdAt,
        public array $siteIds,
        public array $siteNoms,
    ) {}

    public function statutLabel(): string
    {
        return match (true) {
            !$this->actif => 'Désactivé',
            $this->invitationEnAttente => 'Invitation en attente',
            default => 'Actif',
        };
    }
}
