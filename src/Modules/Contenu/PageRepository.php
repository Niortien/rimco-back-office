<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Database;
use App\Shared\Enums\StatutPublication;
use App\Shared\Pagination;
use App\Shared\Uuid;

final class PageRepository
{
    private const string SITE_NOM = '(SELECT s.nom FROM sites s WHERE s.id = p.site_id)';

    private const string SELECT = 'SELECT p.*, ' . self::SITE_NOM . ' AS site_nom,
        (SELECT u.nom FROM users u WHERE u.id = p.auteur_id) AS auteur_nom
        FROM pages p';

    /**
     * Colonnes triables : identifiant de colonne côté interface → expression SQL (liste blanche).
     */
    public const array ORDER_COLUMNS = [
        'titre' => 'p.titre',
        'site' => self::SITE_NOM,
        'slug' => 'p.slug',
        'statut' => 'p.statut',
        'ordre' => 'p.ordre',
        'updatedAt' => 'p.updated_at',
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * @param array<string, mixed> $filters données validées par ContenuSchema::pageFilters()
     * @param list<string>|null    $siteIds sites visibles (null = tous)
     *
     * @return array{items: list<Page>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = 'p.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';
            $params = [...$params, ...$siteIds];
        }

        if (is_string($filters['site'] ?? null)) {
            $where[] = 'p.site_id = ?';
            $params[] = $filters['site'];
        }

        if (($filters['statut'] ?? null) instanceof StatutPublication) {
            $where[] = 'p.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if (is_string($filters['q'] ?? null)) {
            $where[] = '(p.titre LIKE ? OR p.slug LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM pages p' . $whereSql, $params);
        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'site'] ?? self::SITE_NOM;
        $direction = ($filters['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $rows = $this->db->fetchAll(
            self::SELECT . $whereSql . " ORDER BY {$column} {$direction}, p.ordre, p.titre, p.id LIMIT ? OFFSET ?",
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return ['items' => array_map(Page::fromRow(...), $rows), 'pagination' => $pagination->withTotal($total)];
    }

    public function find(string $id): ?Page
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE p.id = ?', [$id]);

        return $row === null ? null : Page::fromRow($row);
    }

    public function findIdBySlug(string $siteId, string $slug): ?string
    {
        $id = $this->db->fetchValue('SELECT id FROM pages WHERE site_id = ? AND slug = ?', [$siteId, $slug]);

        return $id === null ? null : (string) $id;
    }

    public function slugExists(string $siteId, string $slug, ?string $exceptId = null): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM pages WHERE site_id = ? AND slug = ? AND id <> ?',
            [$siteId, $slug, $exceptId ?? ''],
        ) !== null;
    }

    /**
     * @param array<string, mixed> $data données validées et complétées par ContenuService
     */
    public function create(array $data, ?string $auteurId, StatutPublication $statut = StatutPublication::Brouillon): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO pages (id, site_id, slug, titre, corps, seo_titre, meta_description, image_media_id, statut, ordre, auteur_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['site'],
                $data['slug'],
                $data['titre'],
                $data['corps'],
                $data['seoTitre'],
                $data['metaDescription'],
                $data['image'],
                $statut->value,
                $data['ordre'],
                $auteurId,
            ],
        );

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(string $id, array $data): void
    {
        $this->db->execute(
            'UPDATE pages SET slug = ?, titre = ?, corps = ?, seo_titre = ?, meta_description = ?, image_media_id = ?, ordre = ? WHERE id = ?',
            [
                $data['slug'],
                $data['titre'],
                $data['corps'],
                $data['seoTitre'],
                $data['metaDescription'],
                $data['image'],
                $data['ordre'],
                $id,
            ],
        );
    }

    public function updateStatut(string $id, StatutPublication $statut): void
    {
        $this->db->execute('UPDATE pages SET statut = ? WHERE id = ?', [$statut->value, $id]);
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM pages WHERE id = ?', [$id]);
    }

    // ---- API des sites -----------------------------------------------------------------------------------------------

    /**
     * Pages publiées d'un site, dans l'ordre choisi (index site_id, statut, ordre).
     *
     * @return list<Page>
     */
    public function publishedForSite(string $siteId): array
    {
        return array_map(Page::fromRow(...), $this->db->fetchAll(
            self::SELECT . " WHERE p.site_id = ? AND p.statut = 'PUBLIE' ORDER BY p.ordre, p.titre",
            [$siteId],
        ));
    }

    public function findPublishedBySlug(string $siteId, string $slug): ?Page
    {
        $row = $this->db->fetchOne(self::SELECT . " WHERE p.site_id = ? AND p.slug = ? AND p.statut = 'PUBLIE'", [$siteId, $slug]);

        return $row === null ? null : Page::fromRow($row);
    }
}
