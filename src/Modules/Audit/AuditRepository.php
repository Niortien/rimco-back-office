<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Core\Database;
use App\Shared\Pagination;
use App\Shared\Uuid;

/**
 * Accès au journal d'audit : ajout et lecture seulement (aucune méthode de modification ni de suppression).
 */
final class AuditRepository
{
    public function __construct(private readonly Database $db) {}

    /**
     * @param array{user_id: ?string, action: string, ressource_type: ?string, ressource_id: ?string, resultat: string, ip: ?string, user_agent: ?string, contexte: ?string} $row
     */
    public function insert(array $row): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO audit_logs (id, user_id, action, ressource_type, ressource_id, resultat, ip, user_agent, contexte)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $row['user_id'], $row['action'], $row['ressource_type'], $row['ressource_id'], $row['resultat'], $row['ip'], $row['user_agent'], $row['contexte']],
        );

        return $id;
    }

    /**
     * @param array{action?: ?AuditAction, resultat?: ?AuditResultat, user?: ?string, du?: ?string, au?: ?string} $filters
     *
     * @return array{items: list<AuditEntry>, pagination: Pagination}
     */
    public function paginate(array $filters, Pagination $pagination): array
    {
        $where = [];
        $params = [];

        if (($filters['action'] ?? null) !== null) {
            $where[] = 'a.action = ?';
            $params[] = $filters['action']->value;
        }

        if (($filters['resultat'] ?? null) !== null) {
            $where[] = 'a.resultat = ?';
            $params[] = $filters['resultat']->value;
        }

        if (($filters['user'] ?? null) !== null) {
            $where[] = 'a.user_id = ?';
            $params[] = $filters['user'];
        }

        if (($filters['du'] ?? null) !== null) {
            $where[] = 'a.created_at >= ?';
            $params[] = $filters['du'] . ' 00:00:00';
        }

        if (($filters['au'] ?? null) !== null) {
            $where[] = 'a.created_at <= ?';
            $params[] = $filters['au'] . ' 23:59:59';
        }

        $sqlWhere = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM audit_logs a ' . $sqlWhere, $params);
        $pagination = $pagination->withTotal($total);

        $rows = $this->db->fetchAll(
            'SELECT a.*, u.nom AS user_nom FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id '
            . $sqlWhere . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . $pagination->limit . ' OFFSET ' . $pagination->offset(),
            $params,
        );

        return ['items' => array_map(AuditEntry::fromRow(...), $rows), 'pagination' => $pagination];
    }

    /**
     * Historique d'une ressource (ex. un compte utilisateur), le plus récent d'abord.
     *
     * @return list<AuditEntry>
     */
    public function forResource(string $type, string $id, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT a.*, u.nom AS user_nom FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.ressource_type = ? AND a.ressource_id = ?
             ORDER BY a.created_at DESC, a.id DESC LIMIT ' . max(1, min(100, $limit)),
            [$type, $id],
        );

        return array_map(AuditEntry::fromRow(...), $rows);
    }

    /**
     * @return list<AuditEntry>
     */
    public function latest(int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT a.*, u.nom AS user_nom FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.created_at DESC, a.id DESC LIMIT ' . max(1, min(50, $limit)),
        );

        return array_map(AuditEntry::fromRow(...), $rows);
    }
}
