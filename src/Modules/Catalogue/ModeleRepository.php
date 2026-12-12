<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Database;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;
use App\Shared\Pagination;
use App\Shared\Uuid;

final class ModeleRepository
{
    /**
     * Prix « à partir de » : calculé, jamais stocké (aucune colonne à resynchroniser quand une version change).
     * Sous-requête corrélée servie par l'index idx_versions_modele_actif (modele_id, actif, prix).
     */
    public const string PRIX = '(SELECT MIN(v.prix) FROM versions v WHERE v.modele_id = mo.id AND v.actif = 1)';

    private const string NOMBRE_VERSIONS = '(SELECT COUNT(*) FROM versions v WHERE v.modele_id = mo.id)';

    private const string SELECT = 'SELECT mo.*, ma.nom AS marque_nom, ma.slug AS marque_slug, '
        . self::PRIX . ' AS prix_a_partir_de, ' . self::NOMBRE_VERSIONS . ' AS nombre_versions
        FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id';

    /**
     * Colonnes triables : identifiant de colonne côté interface → expression SQL.
     * Seules ces valeurs peuvent finir dans ORDER BY (liste blanche, aucune injection possible).
     */
    public const array ORDER_COLUMNS = [
        'marque' => 'ma.nom',
        'nom' => 'mo.nom',
        'categorie' => 'mo.categorie',
        'statut' => 'mo.statut',
        'versions' => self::NOMBRE_VERSIONS,
        'prix' => self::PRIX,
        'updatedAt' => 'mo.updated_at',
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * Le catalogue reste petit (quelques centaines de modèles) : jointure avec les marques et tri simple suffisent.
     *
     * @param array<string, mixed> $filters données validées par CatalogueSchema::filters()
     * @param list<string>|null    $siteIds sites visibles (null = tous) : seules les marques liées à ces sites
     *
     * @return array{items: list<Modele>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = 'mo.marque_id IN (SELECT sm.marque_id FROM site_marques sm WHERE sm.site_id IN ('
                . implode(',', array_fill(0, count($siteIds), '?')) . '))';
            $params = [...$params, ...$siteIds];
        }

        if (is_string($filters['marque'])) {
            $where[] = 'mo.marque_id = ?';
            $params[] = $filters['marque'];
        }

        if ($filters['statut'] instanceof StatutPublication) {
            $where[] = 'mo.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if ($filters['categorie'] instanceof CategorieVehicule) {
            $where[] = 'mo.categorie = ?';
            $params[] = $filters['categorie']->value;
        }

        if (is_string($filters['q'])) {
            $where[] = '(mo.nom LIKE ? OR mo.accroche LIKE ? OR ma.nom LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like, $like];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $total = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id' . $whereSql,
            $params,
        );

        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'marque'] ?? 'ma.nom';
        $direction = ($filters['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $rows = $this->db->fetchAll(
            self::SELECT . $whereSql
            . " ORDER BY {$column} {$direction}, ma.ordre, mo.ordre, mo.nom, mo.id LIMIT ? OFFSET ?",
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return [
            'items' => array_map(Modele::fromRow(...), $rows),
            'pagination' => $pagination->withTotal($total),
        ];
    }

    public function find(string $id): ?Modele
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE mo.id = ?', [$id]);

        return $row === null ? null : Modele::fromRow($row);
    }

    public function slugExists(string $marqueId, string $slug, ?string $exceptId = null): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM modeles WHERE marque_id = ? AND slug = ? AND id <> ?',
            [$marqueId, $slug, $exceptId ?? ''],
        ) !== null;
    }

    public function findIdBySlug(string $marqueId, string $slug): ?string
    {
        $id = $this->db->fetchValue('SELECT id FROM modeles WHERE marque_id = ? AND slug = ?', [$marqueId, $slug]);

        return $id === null ? null : (string) $id;
    }

    /**
     * @param array<string, mixed> $data données validées par CatalogueSchema::modele()
     */
    public function create(array $data, StatutPublication $statut = StatutPublication::Brouillon): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO modeles (id, marque_id, slug, nom, categorie, accroche, description, image_media_id, statut, ordre)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['marque'],
                $data['slug'],
                $data['nom'],
                $data['categorie'] instanceof CategorieVehicule ? $data['categorie']->value : null,
                $data['accroche'],
                $data['description'],
                $data['image'],
                $statut->value,
                $data['ordre'],
            ],
        );

        return $id;
    }

    /**
     * La marque d'un modèle ne change pas (son adresse sur les sites en dépend).
     *
     * @param array<string, mixed> $data données validées par CatalogueSchema::modele()
     */
    public function update(string $id, array $data): void
    {
        $this->db->execute(
            'UPDATE modeles SET slug = ?, nom = ?, categorie = ?, accroche = ?, description = ?, image_media_id = ?, ordre = ?
             WHERE id = ?',
            [
                $data['slug'],
                $data['nom'],
                $data['categorie'] instanceof CategorieVehicule ? $data['categorie']->value : null,
                $data['accroche'],
                $data['description'],
                $data['image'],
                $data['ordre'],
                $id,
            ],
        );
    }

    public function updateStatut(string $id, StatutPublication $statut): void
    {
        $this->db->execute('UPDATE modeles SET statut = ? WHERE id = ?', [$statut->value, $id]);
    }

    /**
     * Suppression physique (brouillon seulement, vérifié par le service). Versions et galerie suivent (ON DELETE CASCADE).
     */
    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM modeles WHERE id = ?', [$id]);
    }

    /**
     * API : modèles PUBLIÉS d'une marque, dans l'ordre choisi, avec leur prix « à partir de ». Une seule requête.
     *
     * @return list<Modele>
     */
    public function publishedForMarque(string $marqueId, ?CategorieVehicule $categorie = null): array
    {
        $sql = self::SELECT . " WHERE mo.marque_id = ? AND mo.statut = 'PUBLIE'";
        $params = [$marqueId];

        if ($categorie !== null) {
            $sql .= ' AND mo.categorie = ?';
            $params[] = $categorie->value;
        }

        return array_map(Modele::fromRow(...), $this->db->fetchAll($sql . ' ORDER BY mo.ordre, mo.nom', $params));
    }

    /**
     * API : un modèle PUBLIÉ d'une marque, par son slug.
     */
    public function findPublished(string $marqueId, string $slug): ?Modele
    {
        $row = $this->db->fetchOne(
            self::SELECT . " WHERE mo.marque_id = ? AND mo.slug = ? AND mo.statut = 'PUBLIE'",
            [$marqueId, $slug],
        );

        return $row === null ? null : Modele::fromRow($row);
    }

    /**
     * Galerie d'un modèle, dans l'ordre d'affichage.
     *
     * @return list<string> identifiants des images
     */
    public function galleryIds(string $modeleId): array
    {
        return array_map(
            static fn(array $row): string => (string) $row['media_id'],
            $this->db->fetchAll('SELECT media_id FROM modele_medias WHERE modele_id = ? ORDER BY ordre, media_id', [$modeleId]),
        );
    }

    /**
     * Ajoute des images à la fin de la galerie (celles déjà présentes sont ignorées).
     *
     * @param list<string> $mediaIds
     */
    public function addToGallery(string $modeleId, array $mediaIds): void
    {
        $next = (int) $this->db->fetchValue('SELECT COALESCE(MAX(ordre), 0) FROM modele_medias WHERE modele_id = ?', [$modeleId]);

        foreach ($mediaIds as $mediaId) {
            $this->db->execute(
                'INSERT IGNORE INTO modele_medias (modele_id, media_id, ordre) VALUES (?, ?, ?)',
                [$modeleId, $mediaId, ++$next],
            );
        }
    }

    public function removeFromGallery(string $modeleId, string $mediaId): int
    {
        return $this->db->execute('DELETE FROM modele_medias WHERE modele_id = ? AND media_id = ?', [$modeleId, $mediaId]);
    }

    /**
     * Réécrit l'ordre de toute la galerie (1, 2, 3…) selon la liste fournie (à appeler dans une transaction).
     *
     * @param list<string> $mediaIds
     */
    public function reorderGallery(string $modeleId, array $mediaIds): void
    {
        foreach ($mediaIds as $index => $mediaId) {
            $this->db->execute(
                'UPDATE modele_medias SET ordre = ? WHERE modele_id = ? AND media_id = ?',
                [$index + 1, $modeleId, $mediaId],
            );
        }
    }

    public function touch(string $id): void
    {
        $this->db->execute('UPDATE modeles SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
    }
}
