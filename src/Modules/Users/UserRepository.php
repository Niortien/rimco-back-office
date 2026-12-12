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
        $row = $this->db->fetchOne('SELECT id, email, nom, role FROM users WHERE id = ? AND actif = 1', [$id]);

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
            'SELECT id, password_hash FROM users WHERE email = ? AND actif = 1',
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
     * @return list<string>
     */
    private function siteIds(string $userId): array
    {
        $rows = $this->db->fetchAll('SELECT site_id FROM user_sites WHERE user_id = ?', [$userId]);

        return array_map(static fn(array $row): string => (string) $row['site_id'], $rows);
    }
}
