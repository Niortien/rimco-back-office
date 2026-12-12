<?php

declare(strict_types=1);

namespace App\Modules\Users;

/**
 * Liens à usage unique envoyés hors du back-office (copiés par le Super Admin et transmis à la personne).
 */
enum TokenType: string
{
    case Invitation = 'INVITATION';
    case Reinitialisation = 'REINITIALISATION';

    /** Durée de validité en secondes. */
    public function ttl(): int
    {
        return match ($this) {
            self::Invitation => 72 * 3600,
            self::Reinitialisation => 2 * 3600,
        };
    }

    public function path(): string
    {
        return match ($this) {
            self::Invitation => '/invitation/',
            self::Reinitialisation => '/reinitialisation/',
        };
    }
}
