<?php

declare(strict_types=1);

namespace App\Modules\Sites;

use App\Core\Database;

final class SiteRepository
{
    public function __construct(private readonly Database $db) {}

    public function findActiveByKeyHash(string $keyHash): ?Site
    {
        $row = $this->db->fetchOne(
            'SELECT id, code, nom, domaine, actif FROM sites WHERE api_key_hash = ? AND actif = 1',
            [$keyHash],
        );

        return $row === null ? null : Site::fromRow($row);
    }

    public function findByCode(string $code): ?Site
    {
        $row = $this->db->fetchOne('SELECT id, code, nom, domaine, actif FROM sites WHERE code = ?', [$code]);

        return $row === null ? null : Site::fromRow($row);
    }

    /**
     * @param list<string>|null $ids null = tous les sites
     *
     * @return list<Site>
     */
    public function all(?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        $sql = 'SELECT id, code, nom, domaine, actif FROM sites';
        $params = [];

        if ($ids !== null) {
            $sql .= ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = $ids;
        }

        return array_map(Site::fromRow(...), $this->db->fetchAll($sql . ' ORDER BY nom', $params));
    }

    public function create(Site $site, string $keyHash): void
    {
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, ?)',
            [$site->id, $site->code, $site->nom, $site->domaine, $keyHash, $site->actif],
        );
    }

    public function replaceKeyHash(string $id, string $keyHash): void
    {
        $this->db->execute('UPDATE sites SET api_key_hash = ? WHERE id = ?', [$keyHash, $id]);
    }
}
