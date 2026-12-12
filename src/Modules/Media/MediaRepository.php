<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Database;
use App\Shared\Pagination;

final class MediaRepository
{
    private const string SELECT = 'SELECT m.*, s.nom AS site_nom FROM media m LEFT JOIN sites s ON s.id = m.site_id';

    /** Valeur du filtre « site » qui désigne les images partagées par tous les sites. */
    public const string SHARED = 'partage';

    /**
     * Colonnes triables : identifiant de colonne côté interface → colonne SQL.
     * Seules ces valeurs peuvent finir dans ORDER BY (liste blanche, aucune injection possible).
     */
    public const array ORDER_COLUMNS = [
        'createdAt' => 'm.created_at',
        'alt' => 'm.alt',
        'nom' => 'm.original_name',
        'dimensions' => 'm.width',
        'site' => 's.nom',
    ];

    public function __construct(private readonly Database $db) {}

    public function find(string $id): ?Media
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE m.id = ?', [$id]);

        return $row === null ? null : Media::fromRow($row);
    }

    /**
     * Plusieurs images en une requête (évite une requête par image : catalogue, galeries).
     *
     * @param list<string> $ids
     *
     * @return array<string, Media> identifiant → image (les identifiants inconnus sont absents)
     */
    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE m.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids,
        );
        $media = [];

        foreach ($rows as $row) {
            $media[(string) $row['id']] = Media::fromRow($row);
        }

        return $media;
    }

    /**
     * Images proposées dans un sélecteur (logo de marque, image d'un modèle) : images partagées
     * + images des sites indiqués, les plus récentes d'abord.
     *
     * @param list<string>|null $siteIds null = toutes les images
     *
     * @return list<Media>
     */
    public function selectable(?array $siteIds, int $limit): array
    {
        $where = '';

        if ($siteIds !== null) {
            $where = $siteIds === []
                ? ' WHERE m.site_id IS NULL'
                : ' WHERE (m.site_id IS NULL OR m.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . '))';
        }

        return array_map(
            Media::fromRow(...),
            $this->db->fetchAll(self::SELECT . $where . ' ORDER BY m.created_at DESC, m.id DESC LIMIT ?', [...($siteIds ?? []), $limit]),
        );
    }

    /**
     * Fiche existante pour ce contenu ET ce site (null = image partagée). Jamais celle d'un autre site :
     * elle porterait son texte alternatif et ne serait pas visible par le site qui envoie l'image.
     */
    public function findByHashForSite(string $hash, ?string $siteId): ?Media
    {
        $row = $siteId === null
            ? $this->db->fetchOne(self::SELECT . ' WHERE m.hash = ? AND m.site_id IS NULL', [$hash])
            : $this->db->fetchOne(self::SELECT . ' WHERE m.hash = ? AND m.site_id = ?', [$hash, $siteId]);

        return $row === null ? null : Media::fromRow($row);
    }

    public function create(Media $media, ?string $uploadedBy): void
    {
        $this->db->execute(
            'INSERT INTO media (id, site_id, hash, mime, width, height, variants, lqip, alt, original_name, uploaded_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $media->id,
                $media->siteId,
                $media->hash,
                $media->mime,
                $media->width,
                $media->height,
                json_encode($media->variants, JSON_THROW_ON_ERROR),
                $media->lqip,
                $media->alt,
                $media->originalName,
                $uploadedBy,
            ],
        );
    }

    /**
     * Images partagées + images des sites visibles, avec filtres et tri.
     *
     * @param array<string, mixed> $filters données validées par MediaSchema::filters()
     * @param list<string>|null    $siteIds sites visibles (null = tous)
     *
     * @return array{items: list<Media>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = $siteIds === []
                ? 'm.site_id IS NULL'
                : '(m.site_id IS NULL OR m.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . '))';
            $params = [...$params, ...$siteIds];
        }

        if ($filters['site'] === self::SHARED) {
            $where[] = 'm.site_id IS NULL';
        } elseif (is_string($filters['site'])) {
            $where[] = 'm.site_id = ?';
            $params[] = $filters['site'];
        }

        if (is_string($filters['q'])) {
            $where[] = '(m.alt LIKE ? OR m.original_name LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'createdAt'] ?? 'm.created_at';
        $direction = ($filters['ordre'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        $total = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM media m LEFT JOIN sites s ON s.id = m.site_id' . $whereSql,
            $params,
        );

        $rows = $this->db->fetchAll(
            self::SELECT . $whereSql . " ORDER BY {$column} {$direction}, m.id {$direction} LIMIT ? OFFSET ?",
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return [
            'items' => array_map(Media::fromRow(...), $rows),
            'pagination' => $pagination->withTotal($total),
        ];
    }
}
