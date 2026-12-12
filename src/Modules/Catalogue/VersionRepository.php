<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Database;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Uuid;

final class VersionRepository
{
    public function __construct(private readonly Database $db) {}

    /**
     * Versions d'un modèle, dans l'ordre d'affichage (puis par prix croissant).
     *
     * @return list<Version>
     */
    public function forModele(string $modeleId, bool $activesSeulement = false): array
    {
        $sql = 'SELECT * FROM versions WHERE modele_id = ?' . ($activesSeulement ? ' AND actif = 1' : '');

        return array_map(
            Version::fromRow(...),
            $this->db->fetchAll($sql . ' ORDER BY ordre, prix IS NULL, prix, nom', [$modeleId]),
        );
    }

    public function find(string $id): ?Version
    {
        $row = $this->db->fetchOne('SELECT * FROM versions WHERE id = ?', [$id]);

        return $row === null ? null : Version::fromRow($row);
    }

    /**
     * @param array<string, mixed> $data données validées par CatalogueSchema::version()
     */
    public function create(string $modeleId, array $data): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO versions (id, modele_id, nom, prix, carburant, boite, motorisation, puissance_ch, places, equipements, ordre, actif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $modeleId, ...self::values($data)],
        );

        return $id;
    }

    /**
     * @param array<string, mixed> $data données validées par CatalogueSchema::version()
     */
    public function update(string $id, array $data): void
    {
        $this->db->execute(
            'UPDATE versions SET nom = ?, prix = ?, carburant = ?, boite = ?, motorisation = ?, puissance_ch = ?, places = ?,
                equipements = ?, ordre = ?, actif = ?
             WHERE id = ?',
            [...self::values($data), $id],
        );
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM versions WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<mixed>
     */
    private static function values(array $data): array
    {
        return [
            $data['nom'],
            $data['prix'],
            $data['carburant'] instanceof Carburant ? $data['carburant']->value : null,
            $data['boite'] instanceof Boite ? $data['boite']->value : null,
            $data['motorisation'],
            $data['puissanceCh'],
            $data['places'],
            $data['equipements'],
            $data['ordre'],
            $data['actif'],
        ];
    }
}
