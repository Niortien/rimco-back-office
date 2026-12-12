<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Shared\Enums\Role;

final class UserSchema
{
    /** Longueur minimale d'un mot de passe (seul endroit où elle est définie). */
    public const int PASSWORD_MIN = 8;

    /**
     * @return array<string, list<string>>
     */
    public static function login(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function create(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'nom' => ['required', 'string', 'max:120'],
            'role' => ['required', 'enum:' . Role::class],
            'password' => self::passwordRules(),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function changePassword(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'password' => self::passwordRules(),
        ];
    }

    /**
     * Invitation d'un compte par un Super Admin (le mot de passe est choisi par la personne invitée).
     *
     * @return array<string, list<string>>
     */
    public static function invite(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'nom' => ['required', 'string', 'min:2', 'max:120'],
            'role' => ['required', 'enum:' . Role::class],
            'sites' => ['nullable', 'uuids'],
        ];
    }

    /**
     * Nouveau mot de passe choisi par la personne (invitation, réinitialisation, page « Mon compte »).
     *
     * @return array<string, list<string>>
     */
    public static function newPassword(): array
    {
        return [
            'password' => self::passwordRules(),
            'password_confirmation' => ['required', 'string', 'max:72'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function mfaCode(): array
    {
        return ['code' => ['required', 'string', 'max:20']];
    }

    /**
     * Règle unique des mots de passe : PASSWORD_MIN caractères minimum, 72 maximum (limite de bcrypt).
     *
     * @return list<string>
     */
    private static function passwordRules(): array
    {
        return ['required', 'string', 'min:' . self::PASSWORD_MIN, 'max:72'];
    }
}
