<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Database;
use App\Shared\Uuid;

/**
 * Notifications internes du back-office. Le titre ne contient jamais de coordonnée de client :
 * le détail s'ouvre par le lien, avec les contrôles d'accès habituels.
 */
final class NotificationRepository
{
    public function __construct(private readonly Database $db) {}

    public function notify(string $userId, string $type, string $titre, ?string $lien = null): void
    {
        $this->db->execute(
            'INSERT INTO notifications (id, user_id, type, titre, lien) VALUES (?, ?, ?, ?, ?)',
            [Uuid::v7(), $userId, $type, mb_substr($titre, 0, 160), $lien],
        );
    }

    public function unreadCount(string $userId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND lu_at IS NULL', [$userId]);
    }

    /**
     * @return list<Notification>
     */
    public function latest(string $userId, int $limit = 50): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, type, titre, lien, lu_at, created_at FROM notifications WHERE user_id = ?
             ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId],
        );

        return array_map(static fn(array $row): Notification => new Notification(
            id: (string) $row['id'],
            type: (string) $row['type'],
            titre: (string) $row['titre'],
            lien: isset($row['lien']) ? (string) $row['lien'] : null,
            lue: $row['lu_at'] !== null,
            createdAt: (string) $row['created_at'],
        ), $rows);
    }

    public function markAllRead(string $userId): void
    {
        $this->db->execute('UPDATE notifications SET lu_at = NOW() WHERE user_id = ? AND lu_at IS NULL', [$userId]);
    }
}
