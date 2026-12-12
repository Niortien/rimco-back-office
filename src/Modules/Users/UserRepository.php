<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Database;
use App\Shared\Enums\Role;
use App\Shared\Uuid;

final class UserRepository
{
    public function __construct(private readonly Database $db) {}

    public function findActiveById(string $id): ?User
    {
        $row = $this->db->fetchOne('SELECT id, email, nom, role, mfa_enabled_at FROM users WHERE id = ? AND actif = 1', [$id]);

        return $row === null ? null : User::fromRow($row, $this->siteIds($id));
    }

    /**
     * Ligne brute avec l'empreinte du mot de passe : réservée à AuthService.
     *
     * @return array{id: string, password_hash: string}|null
     */
    public function findCredentialsByEmail(string $email): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT id, password_hash FROM users WHERE email = ? AND actif = 1 AND password_hash IS NOT NULL',
            [mb_strtolower($email)],
        );

        return $row === null ? null : ['id' => (string) $row['id'], 'password_hash' => (string) $row['password_hash']];
    }

    /**
     * Empreinte bcrypt actuelle d'un compte actif (null sinon) : réservée au contrôle de session.
     */
    public function passwordHash(string $id): ?string
    {
        $hash = $this->db->fetchValue('SELECT password_hash FROM users WHERE id = ? AND actif = 1', [$id]);

        return is_string($hash) ? $hash : null;
    }

    public function emailExists(string $email): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM users WHERE email = ?', [mb_strtolower($email)]) !== null;
    }

    /**
     * @param list<string> $siteIds
     *
     * @return string identifiant du compte créé
     */
    public function create(string $email, string $nom, string $passwordHash, Role $role, array $siteIds): string
    {
        $id = Uuid::v7();

        $this->db->transaction(function () use ($id, $email, $nom, $passwordHash, $role, $siteIds): void {
            $this->db->execute(
                'INSERT INTO users (id, email, nom, password_hash, role) VALUES (?, ?, ?, ?, ?)',
                [$id, mb_strtolower($email), $nom, $passwordHash, $role->value],
            );

            foreach ($siteIds as $siteId) {
                $this->db->execute('INSERT INTO user_sites (user_id, site_id) VALUES (?, ?)', [$id, $siteId]);
            }
        });

        return $id;
    }

    public function updatePasswordHash(string $id, string $passwordHash): void
    {
        $this->db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [$passwordHash, $id]);
    }

    public function touchLastLogin(string $id): void
    {
        $this->db->execute('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$id]);
    }

    /**
     * Comptes pour l'écran « Utilisateurs », avec leurs sites. Une invitation en attente = pas encore de mot de passe.
     *
     * @return list<UserSummary>
     */
    public function listForAdmin(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, email, nom, role, actif, password_hash IS NULL AS invite, mfa_enabled_at, last_login_at, created_at
             FROM users ORDER BY actif DESC, nom',
        );
        $sites = $this->db->fetchAll(
            'SELECT us.user_id, s.id, s.nom FROM user_sites us JOIN sites s ON s.id = us.site_id ORDER BY s.nom',
        );
        $byUser = [];

        foreach ($sites as $site) {
            $byUser[(string) $site['user_id']][(string) $site['id']] = (string) $site['nom'];
        }

        return array_map(static function (array $row) use ($byUser): UserSummary {
            $userSites = $byUser[(string) $row['id']] ?? [];

            return new UserSummary(
                id: (string) $row['id'],
                email: (string) $row['email'],
                nom: (string) $row['nom'],
                role: Role::from((string) $row['role']),
                actif: (int) $row['actif'] === 1,
                invitationEnAttente: (int) $row['invite'] === 1,
                mfaEnabled: $row['mfa_enabled_at'] !== null,
                lastLoginAt: isset($row['last_login_at']) ? (string) $row['last_login_at'] : null,
                createdAt: (string) $row['created_at'],
                siteIds: array_keys($userSites),
                siteNoms: array_values($userSites),
            );
        }, $rows);
    }

    public function findSummary(string $id): ?UserSummary
    {
        foreach ($this->listForAdmin() as $user) {
            if ($user->id === $id) {
                return $user;
            }
        }

        return null;
    }

    /**
     * Compte invité : pas de mot de passe tant que l'invitation n'est pas acceptée (connexion impossible).
     *
     * @param list<string> $siteIds
     */
    public function createInvited(string $email, string $nom, Role $role, array $siteIds, string $createdBy): string
    {
        $id = Uuid::v7();

        $this->db->transaction(function () use ($id, $email, $nom, $role, $siteIds, $createdBy): void {
            $this->db->execute(
                'INSERT INTO users (id, email, nom, password_hash, role, created_by) VALUES (?, ?, ?, NULL, ?, ?)',
                [$id, mb_strtolower($email), $nom, $role->value, $createdBy],
            );
            $this->replaceSites($id, $siteIds);
        });

        return $id;
    }

    public function updateRole(string $id, Role $role): void
    {
        $this->db->execute('UPDATE users SET role = ? WHERE id = ?', [$role->value, $id]);
    }

    /**
     * @param list<string> $siteIds
     */
    public function updateSites(string $id, array $siteIds): void
    {
        $this->db->transaction(fn() => $this->replaceSites($id, $siteIds));
    }

    public function setActive(string $id, bool $actif): void
    {
        $this->db->execute('UPDATE users SET actif = ? WHERE id = ?', [$actif ? 1 : 0, $id]);
    }

    public function countActiveSuperAdmins(): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM users WHERE role = ? AND actif = 1 AND password_hash IS NOT NULL',
            [Role::SuperAdmin->value],
        );
    }

    /**
     * Données de double authentification d'un compte actif (secret chiffré, dernier pas, codes de secours hachés).
     *
     * @return array{secret: ?string, enabled: bool, lastStep: ?int, recovery: list<string>}|null
     */
    public function mfaData(string $id): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT mfa_secret, mfa_enabled_at, mfa_last_step, mfa_recovery_codes FROM users WHERE id = ? AND actif = 1',
            [$id],
        );

        if ($row === null) {
            return null;
        }

        $recovery = is_string($row['mfa_recovery_codes']) ? json_decode($row['mfa_recovery_codes'], true) : [];

        return [
            'secret' => isset($row['mfa_secret']) ? (string) $row['mfa_secret'] : null,
            'enabled' => $row['mfa_enabled_at'] !== null,
            'lastStep' => isset($row['mfa_last_step']) ? (int) $row['mfa_last_step'] : null,
            'recovery' => is_array($recovery) ? array_values(array_filter($recovery, 'is_string')) : [],
        ];
    }

    /**
     * @param list<string> $recoveryHashes
     */
    public function enableMfa(string $id, string $encryptedSecret, int $step, array $recoveryHashes): void
    {
        $this->db->execute(
            'UPDATE users SET mfa_secret = ?, mfa_enabled_at = NOW(), mfa_last_step = ?, mfa_recovery_codes = ? WHERE id = ?',
            [$encryptedSecret, $step, json_encode($recoveryHashes, JSON_THROW_ON_ERROR), $id],
        );
    }

    /**
     * Enregistre le pas accepté, seulement s'il est plus récent (deux connexions simultanées ne réutilisent pas un code).
     */
    public function advanceMfaStep(string $id, int $step): bool
    {
        return $this->db->execute(
            'UPDATE users SET mfa_last_step = ? WHERE id = ? AND (mfa_last_step IS NULL OR mfa_last_step < ?)',
            [$step, $id, $step],
        ) === 1;
    }

    /**
     * @param list<string> $remainingHashes
     */
    public function updateRecoveryCodes(string $id, array $remainingHashes): void
    {
        $this->db->execute(
            'UPDATE users SET mfa_recovery_codes = ? WHERE id = ?',
            [json_encode($remainingHashes, JSON_THROW_ON_ERROR), $id],
        );
    }

    public function resetMfa(string $id): void
    {
        $this->db->execute(
            'UPDATE users SET mfa_secret = NULL, mfa_enabled_at = NULL, mfa_last_step = NULL, mfa_recovery_codes = NULL WHERE id = ?',
            [$id],
        );
    }

    /**
     * @param list<string> $siteIds
     */
    private function replaceSites(string $userId, array $siteIds): void
    {
        $this->db->execute('DELETE FROM user_sites WHERE user_id = ?', [$userId]);

        foreach (array_unique($siteIds) as $siteId) {
            $this->db->execute('INSERT INTO user_sites (user_id, site_id) VALUES (?, ?)', [$userId, $siteId]);
        }
    }

    /**
     * @return list<string>
     */
    private function siteIds(string $userId): array
    {
        $rows = $this->db->fetchAll('SELECT site_id FROM user_sites WHERE user_id = ?', [$userId]);

        return array_map(static fn(array $row): string => (string) $row['site_id'], $rows);
    }
}
