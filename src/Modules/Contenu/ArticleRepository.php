<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Database;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use App\Shared\Pagination;
use App\Shared\Uuid;

final class ArticleRepository
{
    /** Nom du site par sous-requête (pas de jointure dans une liste triée : voir docs/architecture.md, Performance). */
    private const string SITE_NOM = '(SELECT s.nom FROM sites s WHERE s.id = a.site_id)';

    private const string SELECT = 'SELECT a.*, ' . self::SITE_NOM . ' AS site_nom,
        (SELECT CONCAT(ma.nom, \' \', mo.nom) FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id WHERE mo.id = a.modele_id) AS modele_nom,
        (SELECT u.nom FROM users u WHERE u.id = a.auteur_id) AS auteur_nom
        FROM articles a';

    /**
     * Article visible par un site à l'instant « ? » (deux fois le même instant, fourni par PHP) :
     * publié, date de publication atteinte, date de fin pas encore atteinte. Même règle que EtatArticle::of().
     */
    private const string VISIBLE = "a.statut = 'PUBLIE' AND (a.publie_le IS NULL OR a.publie_le <= ?) AND (a.fin_le IS NULL OR a.fin_le > ?)";

    /**
     * Colonnes triables : identifiant de colonne côté interface → expression SQL.
     * Seules ces valeurs peuvent finir dans ORDER BY (liste blanche, aucune injection possible).
     */
    public const array ORDER_COLUMNS = [
        'titre' => 'a.titre',
        'site' => self::SITE_NOM,
        'type' => 'a.type',
        'statut' => 'a.statut',
        'publieLe' => 'a.publie_le',
        'updatedAt' => 'a.updated_at',
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * @param array<string, mixed> $filters données validées par ContenuSchema::articleFilters()
     * @param list<string>|null    $siteIds sites visibles (null = tous)
     *
     * @return array{items: list<Article>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = 'a.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';
            $params = [...$params, ...$siteIds];
        }

        if (is_string($filters['site'] ?? null)) {
            $where[] = 'a.site_id = ?';
            $params[] = $filters['site'];
        }

        if (($filters['type'] ?? null) instanceof TypeArticle) {
            $where[] = 'a.type = ?';
            $params[] = $filters['type']->value;
        }

        if (($filters['statut'] ?? null) instanceof StatutPublication) {
            $where[] = 'a.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if (is_string($filters['q'] ?? null)) {
            $where[] = '(a.titre LIKE ? OR a.chapo LIKE ? OR a.slug LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like, $like];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM articles a' . $whereSql, $params);
        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'updatedAt'] ?? 'a.updated_at';
        $direction = ($filters['ordre'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        $rows = $this->db->fetchAll(
            self::SELECT . $whereSql . " ORDER BY {$column} {$direction}, a.id {$direction} LIMIT ? OFFSET ?",
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return ['items' => array_map(Article::fromRow(...), $rows), 'pagination' => $pagination->withTotal($total)];
    }

    public function find(string $id): ?Article
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE a.id = ?', [$id]);

        return $row === null ? null : Article::fromRow($row);
    }

    public function findIdBySlug(string $siteId, string $slug): ?string
    {
        $id = $this->db->fetchValue('SELECT id FROM articles WHERE site_id = ? AND slug = ?', [$siteId, $slug]);

        return $id === null ? null : (string) $id;
    }

    public function slugExists(string $siteId, string $slug, ?string $exceptId = null): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM articles WHERE site_id = ? AND slug = ? AND id <> ?',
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
            'INSERT INTO articles (id, site_id, type, titre, slug, chapo, corps, image_media_id, statut, publie_le, fin_le, modele_id, auteur_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['site'],
                $data['type'] instanceof TypeArticle ? $data['type']->value : null,
                $data['titre'],
                $data['slug'],
                $data['chapo'],
                $data['corps'],
                $data['image'],
                $statut->value,
                $data['publieLe'],
                $data['finLe'],
                $data['modele'],
                $auteurId,
            ],
        );

        return $id;
    }

    /**
     * Le site d'un article ne change pas (son adresse et ses droits en dépendent) : pour un autre site, on duplique.
     *
     * @param array<string, mixed> $data
     */
    public function update(string $id, array $data): void
    {
        $this->db->execute(
            'UPDATE articles SET type = ?, titre = ?, slug = ?, chapo = ?, corps = ?, image_media_id = ?, publie_le = ?, fin_le = ?, modele_id = ?
             WHERE id = ?',
            [
                $data['type'] instanceof TypeArticle ? $data['type']->value : null,
                $data['titre'],
                $data['slug'],
                $data['chapo'],
                $data['corps'],
                $data['image'],
                $data['publieLe'],
                $data['finLe'],
                $data['modele'],
                $id,
            ],
        );
    }

    public function updateStatut(string $id, StatutPublication $statut, ?string $publieLe): void
    {
        $this->db->execute('UPDATE articles SET statut = ?, publie_le = ? WHERE id = ?', [$statut->value, $publieLe, $id]);
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM articles WHERE id = ?', [$id]);
    }

    // ---- API des sites -----------------------------------------------------------------------------------------------

    /**
     * Articles visibles d'un site, les plus récents d'abord. Deux requêtes (total + page), index (site_id[, type], statut, publie_le).
     *
     * @return array{items: list<Article>, pagination: Pagination}
     */
    public function visibleForSite(string $siteId, ?TypeArticle $type, string $now, Pagination $pagination): array
    {
        $where = ' WHERE a.site_id = ? AND ' . self::VISIBLE;
        $params = [$siteId, $now, $now];

        if ($type !== null) {
            $where .= ' AND a.type = ?';
            $params[] = $type->value;
        }

        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM articles a' . $where, $params);
        $rows = $this->db->fetchAll(
            self::SELECT . $where . ' ORDER BY a.publie_le DESC, a.id DESC LIMIT ? OFFSET ?',
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return ['items' => array_map(Article::fromRow(...), $rows), 'pagination' => $pagination->withTotal($total)];
    }

    public function findVisibleBySlug(string $siteId, string $slug, string $now): ?Article
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE a.site_id = ? AND a.slug = ? AND ' . self::VISIBLE, [$siteId, $slug, $now, $now]);

        return $row === null ? null : Article::fromRow($row);
    }

    // ---- Modèles du catalogue liés (lecture seule) -----------------------------------------------------------------

    /**
     * Modèles proposés pour une promotion : ceux des marques affichées par les sites indiqués (tous statuts :
     * on peut préparer la promotion d'un modèle encore en brouillon).
     *
     * @param list<string>|null $siteIds null = tous
     *
     * @return list<array{id: string, nom: string, marque: string}>
     */
    public function selectableModeles(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $where = $siteIds === null ? '' : ' WHERE mo.marque_id IN (SELECT sm.marque_id FROM site_marques sm WHERE sm.site_id IN ('
            . implode(',', array_fill(0, count($siteIds), '?')) . '))';

        return array_map(
            static fn(array $row): array => ['id' => (string) $row['id'], 'nom' => (string) $row['nom'], 'marque' => (string) $row['marque']],
            $this->db->fetchAll(
                'SELECT mo.id, mo.nom, ma.nom AS marque FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id'
                . $where . ' ORDER BY ma.ordre, ma.nom, mo.ordre, mo.nom',
                $siteIds ?? [],
            ),
        );
    }

    /**
     * Le modèle appartient-il à une marque affichée par ce site ?
     */
    public function modeleBelongsToSite(string $modeleId, string $siteId): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM modeles mo INNER JOIN site_marques sm ON sm.marque_id = mo.marque_id WHERE mo.id = ? AND sm.site_id = ?',
            [$modeleId, $siteId],
        ) !== null;
    }

    /**
     * API : modèles liés servis au site, en UNE requête pour tout un lot d'articles. Seulement les modèles PUBLIÉS
     * d'une marque ACTIVE affichée par ce site (sinon le lien est simplement absent : null).
     *
     * @param list<string> $ids
     *
     * @return array<string, array{slug: string, nom: string, marque: array{slug: string, nom: string}}>
     */
    public function publishedModeles(array $ids, string $siteId): array
    {
        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->fetchAll(
            "SELECT mo.id, mo.slug, mo.nom, ma.slug AS marque_slug, ma.nom AS marque_nom
             FROM modeles mo
             INNER JOIN marques ma ON ma.id = mo.marque_id AND ma.actif = 1
             INNER JOIN site_marques sm ON sm.marque_id = ma.id AND sm.site_id = ?
             WHERE mo.statut = 'PUBLIE' AND mo.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')',
            [$siteId, ...$ids],
        );
        $modeles = [];

        foreach ($rows as $row) {
            $modeles[(string) $row['id']] = [
                'slug' => (string) $row['slug'],
                'nom' => (string) $row['nom'],
                'marque' => ['slug' => (string) $row['marque_slug'], 'nom' => (string) $row['marque_nom']],
            ];
        }

        return $modeles;
    }

    /**
     * Démonstration : identifiant d'un modèle par slugs de marque et de modèle (null si le catalogue n'est pas chargé).
     */
    public function findModeleId(string $marqueSlug, string $modeleSlug): ?string
    {
        $id = $this->db->fetchValue(
            'SELECT mo.id FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id WHERE ma.slug = ? AND mo.slug = ?',
            [$marqueSlug, $modeleSlug],
        );

        return $id === null ? null : (string) $id;
    }
}
