<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Database;
use App\Modules\Leads\Lead;
use App\Modules\Leads\LeadRepository;

/**
 * Agrégations du tableau de bord. Le SQL du module est ici et nulle part ailleurs.
 *
 * Chaque méthode reçoit les sites visibles de l'utilisateur (null = tous, liste vide = aucun) :
 * un utilisateur limité à un site ne peut donc jamais compter les demandes d'un autre site.
 * Six requêtes au total par affichage, aucune boucle de requêtes.
 */
final class DashboardRepository
{
    public function __construct(private readonly Database $db) {}

    /**
     * Effectif par site et par statut (les sites sans demande ressortent avec un statut null).
     *
     * @param list<string>|null $siteIds
     *
     * @return list<array{site_id: string, site_nom: string, statut: ?string, n: int}>
     */
    public function countsBySiteAndStatus(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        // Deux requêtes plutôt qu'une jointure sites ⟕ leads : le comptage se fait alors entièrement dans
        // l'index (site_id, statut, …), sans table temporaire (mesuré : 288 ms → 126 ms sur 50 000 demandes).
        [$siteWhere, $siteParams] = $this->siteFilter('id', $siteIds);
        $sites = $this->db->fetchAll('SELECT id, nom FROM sites' . $siteWhere . ' ORDER BY nom', $siteParams);

        [$where, $params] = $this->siteFilter('site_id', $siteIds);
        $counts = [];

        foreach ($this->db->fetchAll('SELECT site_id, statut, COUNT(*) AS n FROM leads' . $where . ' GROUP BY site_id, statut', $params) as $row) {
            $counts[(string) $row['site_id']][(string) $row['statut']] = (int) $row['n'];
        }

        $rows = [];

        foreach ($sites as $site) {
            $id = (string) $site['id'];
            $perStatut = $counts[$id] ?? [];
            ksort($perStatut);

            if ($perStatut === []) {
                $rows[] = ['site_id' => $id, 'site_nom' => (string) $site['nom'], 'statut' => null, 'n' => 0];
            }

            foreach ($perStatut as $statut => $n) {
                $rows[] = ['site_id' => $id, 'site_nom' => (string) $site['nom'], 'statut' => (string) $statut, 'n' => $n];
            }
        }

        return $rows;
    }

    /**
     * Demandes reçues par jour entre deux dates (de $from inclus à $to exclu, format AAAA-MM-JJ).
     *
     * @param list<string>|null $siteIds
     *
     * @return array<string, int> jour (AAAA-MM-JJ) => effectif
     */
    public function dailyCounts(?array $siteIds, string $from, string $to): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->siteFilter('l.site_id', $siteIds, 'l.created_at >= ? AND l.created_at < ?');

        $rows = $this->db->fetchAll(
            'SELECT DATE(l.created_at) AS jour, COUNT(*) AS n FROM leads l' . $where . ' GROUP BY jour',
            [$from . ' 00:00:00', $to . ' 00:00:00', ...$params],
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['jour']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Les demandes à contacter (nouvelles ou attribuées) les plus récentes.
     *
     * @param list<string>|null $siteIds
     * @param string|null       $ownerId si renseigné : seulement les demandes attribuées à cet utilisateur
     *
     * @return list<Lead>
     */
    public function recentNew(?array $siteIds, int $limit, ?string $ownerId = null): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->siteFilter('l.site_id', $siteIds, "l.statut IN ('NOUVEAU', 'ATTRIBUE')");

        if ($ownerId !== null) {
            $where .= ' AND l.assigne_id = ?';
            $params[] = $ownerId;
        }

        $rows = $this->db->fetchAll(
            'SELECT l.*, ' . LeadRepository::SITE_NOM . ' AS site_nom FROM leads l' . $where
            . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . max(1, $limit),
            $params,
        );

        return array_map(Lead::fromRow(...), $rows);
    }

    /**
     * Demandes dont la date souhaitée tombe dans la semaine (de $monday à $sunday inclus, format AAAA-MM-JJ).
     *
     * @param list<string>|null $siteIds
     *
     * @return list<Lead>
     */
    public function agenda(?array $siteIds, string $monday, string $sunday, ?string $ownerId = null): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->siteFilter('l.site_id', $siteIds, 'l.date_souhaitee BETWEEN ? AND ?');
        $params = [$monday, $sunday, ...$params];

        if ($ownerId !== null) {
            $where .= ' AND l.assigne_id = ?';
            $params[] = $ownerId;
        }

        $rows = $this->db->fetchAll(
            'SELECT l.*, ' . LeadRepository::SITE_NOM . ' AS site_nom FROM leads l' . $where
            . ' ORDER BY l.date_souhaitee, l.created_at, l.id LIMIT 100',
            $params,
        );

        return array_map(Lead::fromRow(...), $rows);
    }

    /**
     * Images visibles : celles des sites de l'utilisateur et les images partagées (sans site).
     *
     * @param list<string>|null $siteIds
     */
    public function mediaCount(?array $siteIds): int
    {
        if ($siteIds === null) {
            return (int) $this->db->fetchValue('SELECT COUNT(*) FROM media');
        }

        if ($siteIds === []) {
            return (int) $this->db->fetchValue('SELECT COUNT(*) FROM media WHERE site_id IS NULL');
        }

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM media WHERE site_id IS NULL OR site_id IN (' . $this->placeholders($siteIds) . ')',
            $siteIds,
        );
    }

    /**
     * Construit la clause WHERE : condition fixe éventuelle puis filtre sur les sites visibles.
     * L'ordre des paramètres renvoyés suit l'ordre des « ? » de la clause (condition fixe d'abord, sites ensuite).
     *
     * @param list<string>|null $siteIds
     *
     * @return array{0: string, 1: list<string>}
     */
    private function siteFilter(string $column, ?array $siteIds, string $condition = ''): array
    {
        $parts = $condition === '' ? [] : [$condition];
        $params = [];

        if ($siteIds !== null) {
            $parts[] = $column . ' IN (' . $this->placeholders($siteIds) . ')';
            $params = $siteIds;
        }

        return [$parts === [] ? '' : ' WHERE ' . implode(' AND ', $parts), $params];
    }

    /**
     * @param list<string> $values
     */
    private function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
