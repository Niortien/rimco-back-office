<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Database;
use App\Shared\Enums\Role;
use App\Shared\Uuid;

/**
 * Règles d'attribution et commerciaux pouvant recevoir des demandes.
 */
final class AssignmentRepository
{
    private const string SELECT = 'SELECT r.*, s.nom AS site_nom, u.nom AS user_nom
        FROM assignment_rules r JOIN sites s ON s.id = r.site_id LEFT JOIN users u ON u.id = r.user_id';

    public function __construct(private readonly Database $db) {}

    /**
     * @param list<string>|null $siteIds
     *
     * @return list<AssignmentRule>
     */
    public function all(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $where = $siteIds === null ? '' : ' WHERE r.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';

        return array_map(
            AssignmentRule::fromRow(...),
            $this->db->fetchAll(self::SELECT . $where . ' ORDER BY s.nom, r.priorite, r.created_at', $siteIds ?? []),
        );
    }

    public function find(string $id): ?AssignmentRule
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE r.id = ?', [$id]);

        return $row === null ? null : AssignmentRule::fromRow($row);
    }

    /**
     * Règles actives d'un site, verrouillées jusqu'à la fin de la transaction (le tourniquet ne distribue
     * jamais deux demandes simultanées au même commercial par erreur).
     *
     * @return list<AssignmentRule>
     */
    public function activeForSiteForUpdate(string $siteId): array
    {
        return array_map(AssignmentRule::fromRow(...), $this->db->fetchAll(
            'SELECT r.* FROM assignment_rules r WHERE r.site_id = ? AND r.actif = 1 ORDER BY r.priorite, r.created_at FOR UPDATE',
            [$siteId],
        ));
    }

    public function create(string $siteId, ?string $type, ?string $agence, ModeAttribution $mode, ?string $userId, int $priorite): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO assignment_rules (id, site_id, type, agence, mode, user_id, priorite) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $siteId, $type, $agence, $mode->value, $userId, $priorite],
        );

        return $id;
    }

    public function setActive(string $id, bool $actif): void
    {
        $this->db->execute('UPDATE assignment_rules SET actif = ? WHERE id = ?', [$actif ? 1 : 0, $id]);
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM assignment_rules WHERE id = ?', [$id]);
    }

    public function rememberLast(string $ruleId, string $userId): void
    {
        $this->db->execute('UPDATE assignment_rules SET dernier_user_id = ? WHERE id = ?', [$userId, $ruleId]);
    }

    /**
     * Commerciaux actifs rattachés au site, dans un ordre stable (celui du tourniquet).
     *
     * @return list<array{id: string, nom: string}>
     */
    public function commercialsForSite(string $siteId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT u.id, u.nom FROM users u JOIN user_sites us ON us.user_id = u.id
             WHERE us.site_id = ? AND u.role = ? AND u.actif = 1 AND u.password_hash IS NOT NULL ORDER BY u.id',
            [$siteId, Role::Commercial->value],
        );

        return array_map(static fn(array $r): array => ['id' => (string) $r['id'], 'nom' => (string) $r['nom']], $rows);
    }

    /**
     * Commerciaux actifs des sites donnés (null = tous), pour les listes de choix.
     *
     * @param list<string>|null $siteIds
     *
     * @return list<array{id: string, nom: string, sites: list<string>}>
     */
    public function commercials(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $where = $siteIds === null ? '' : ' AND us.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';
        $rows = $this->db->fetchAll(
            'SELECT u.id, u.nom, us.site_id FROM users u JOIN user_sites us ON us.user_id = u.id
             WHERE u.role = ? AND u.actif = 1 AND u.password_hash IS NOT NULL' . $where . ' ORDER BY u.nom, u.id',
            [Role::Commercial->value, ...($siteIds ?? [])],
        );
        $byUser = [];

        foreach ($rows as $row) {
            $id = (string) $row['id'];
            $byUser[$id] ??= ['id' => $id, 'nom' => (string) $row['nom'], 'sites' => []];
            $byUser[$id]['sites'][] = (string) $row['site_id'];
        }

        return array_values($byUser);
    }
}
