<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Database;
use App\Shared\Uuid;

/**
 * Liens à usage unique. Le jeton n'est jamais stocké : seulement son empreinte SHA-256.
 * Le jeton en clair est affiché UNE fois au Super Admin qui le crée, puis il est perdu.
 */
final class UserTokenRepository
{
    public function __construct(private readonly Database $db) {}

    /**
     * Crée un jeton (et invalide les jetons encore valables du même type pour ce compte).
     *
     * @return string jeton en clair, à transmettre (64 caractères hexadécimaux, 256 bits)
     */
    public function issue(string $userId, TokenType $type, ?string $createdBy): string
    {
        $token = bin2hex(random_bytes(32));

        $this->db->transaction(function () use ($userId, $type, $createdBy, $token): void {
            $this->db->execute(
                'UPDATE user_tokens SET used_at = NOW() WHERE user_id = ? AND type = ? AND used_at IS NULL',
                [$userId, $type->value],
            );
            $this->db->execute(
                'INSERT INTO user_tokens (id, user_id, type, token_hash, expires_at, created_by)
                 VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), ?)',
                [Uuid::v7(), $userId, $type->value, self::hash($token), $type->ttl(), $createdBy],
            );
        });

        return $token;
    }

    /**
     * Compte visé par un jeton encore valable (non utilisé, non expiré, compte actif), sans le consommer.
     */
    public function findUserId(string $token, TokenType $type): ?string
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $id = $this->db->fetchValue(
            'SELECT t.user_id FROM user_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.type = ? AND t.used_at IS NULL AND t.expires_at > NOW() AND u.actif = 1',
            [self::hash($token), $type->value],
        );

        return is_string($id) ? $id : null;
    }

    /**
     * Consomme le jeton : retourne false s'il a déjà servi (deux onglets, rejeu). À appeler dans la transaction de l'action.
     */
    public function consume(string $token, TokenType $type): bool
    {
        return $this->db->execute(
            'UPDATE user_tokens SET used_at = NOW() WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > NOW()',
            [self::hash($token), $type->value],
        ) === 1;
    }

    public function hasPendingInvitation(string $userId): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM user_tokens WHERE user_id = ? AND type = ? AND used_at IS NULL AND expires_at > NOW()',
            [$userId, TokenType::Invitation->value],
        ) !== null;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
