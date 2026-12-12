<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Database;
use App\Shared\Uuid;

final class MarqueRepository
{
    /** Compteurs lus par sous-requêtes (index uq_modeles_marque_slug / idx_modeles_marque_statut_ordre). */
    private const string SELECT = "SELECT m.*,
            (SELECT COUNT(*) FROM modeles mo WHERE mo.marque_id = m.id) AS nombre_modeles,
            (SELECT COUNT(*) FROM modeles mo WHERE mo.marque_id = m.id AND mo.statut = 'PUBLIE') AS nombre_publies
        FROM marques m";

    public function __construct(private readonly Database $db) {}

    /**
     * Marques visibles, dans l'ordre d'affichage, avec leurs sites (une requête pour les marques, une pour les liaisons).
     *
     * @param list<string>|null $siteIds sites visibles (null = toutes les marques, même celles liées à aucun site)
     *
     * @return list<Marque>
     */
    public function all(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $params = [];
        $where = '';

        if ($siteIds !== null) {
            $where = ' WHERE m.id IN (SELECT sm.marque_id FROM site_marques sm WHERE sm.site_id IN (' . self::placeholders($siteIds) . '))';
            $params = $siteIds;
        }

        $rows = $this->db->fetchAll(self::SELECT . $where . ' ORDER BY m.ordre, m.nom', $params);
        $sites = $this->siteIdsFor(array_map(static fn(array $row): string => (string) $row['id'], $rows));

        return array_map(
            static fn(array $row): Marque => Marque::fromRow($row, $sites[(string) $row['id']] ?? []),
            $rows,
        );
    }

    public function find(string $id): ?Marque
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE m.id = ?', [$id]);

        return $row === null ? null : Marque::fromRow($row, $this->siteIdsFor([$id])[$id] ?? []);
    }

    public function slugExists(string $slug, ?string $exceptId = null): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM marques WHERE slug = ? AND id <> ?',
            [$slug, $exceptId ?? ''],
        ) !== null;
    }

    public function findIdBySlug(string $slug): ?string
    {
        $id = $this->db->fetchValue('SELECT id FROM marques WHERE slug = ?', [$slug]);

        return $id === null ? null : (string) $id;
    }

    /**
     * @param array<string, mixed> $data données validées par CatalogueSchema::marque()
     */
    public function create(array $data): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO marques (id, slug, nom, logo_media_id, description, ordre, actif) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $data['slug'], $data['nom'], $data['logo'], $data['description'], $data['ordre'], $data['actif']],
        );

        return $id;
    }

    /**
     * @param array<string, mixed> $data données validées par CatalogueSchema::marque()
     */
    public function update(string $id, array $data): void
    {
        $this->db->execute(
            'UPDATE marques SET slug = ?, nom = ?, logo_media_id = ?, description = ?, ordre = ?, actif = ? WHERE id = ?',
            [$data['slug'], $data['nom'], $data['logo'], $data['description'], $data['ordre'], $data['actif'], $id],
        );
    }

    /**
     * Remplace les sites qui affichent la marque (à appeler dans une transaction).
     *
     * @param list<string> $siteIds
     */
    public function replaceSites(string $marqueId, array $siteIds): void
    {
        $this->db->execute('DELETE FROM site_marques WHERE marque_id = ?', [$marqueId]);

        foreach ($siteIds as $siteId) {
            $this->db->execute('INSERT INTO site_marques (site_id, marque_id) VALUES (?, ?)', [$siteId, $marqueId]);
        }
    }

    public function linkSite(string $marqueId, string $siteId): void
    {
        $this->db->execute('INSERT IGNORE INTO site_marques (site_id, marque_id) VALUES (?, ?)', [$siteId, $marqueId]);
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM marques WHERE id = ?', [$id]);
    }

    /**
     * API : marques ACTIVES liées au site, avec le nombre de modèles publiés.
     *
     * @return list<Marque>
     */
    public function activeForSite(string $siteId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' INNER JOIN site_marques sm ON sm.marque_id = m.id AND sm.site_id = ?
              WHERE m.actif = 1 ORDER BY m.ordre, m.nom',
            [$siteId],
        );

        return array_map(static fn(array $row): Marque => Marque::fromRow($row, [$siteId]), $rows);
    }

    /**
     * API : une marque ACTIVE liée au site, par son slug. null si elle n'existe pas ou n'est pas affichée par ce site.
     */
    public function activeForSiteBySlug(string $siteId, string $slug): ?Marque
    {
        $row = $this->db->fetchOne(
            self::SELECT . ' INNER JOIN site_marques sm ON sm.marque_id = m.id AND sm.site_id = ?
              WHERE m.actif = 1 AND m.slug = ?',
            [$siteId, $slug],
        );

        return $row === null ? null : Marque::fromRow($row, [$siteId]);
    }

    /**
     * @param list<string> $marqueIds
     *
     * @return array<string, list<string>> identifiant de marque → identifiants de sites
     */
    private function siteIdsFor(array $marqueIds): array
    {
        if ($marqueIds === []) {
            return [];
        }

        $rows = $this->db->fetchAll(
            'SELECT marque_id, site_id FROM site_marques WHERE marque_id IN (' . self::placeholders($marqueIds) . ')',
            $marqueIds,
        );
        $sites = [];

        foreach ($rows as $row) {
            $sites[(string) $row['marque_id']][] = (string) $row['site_id'];
        }

        return $sites;
    }

    /**
     * @param list<string> $values
     */
    private static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
