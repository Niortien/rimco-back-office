<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Core\Database;
use App\Shared\Enums\Role;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;
use App\Shared\Pagination;
use App\Shared\Uuid;

/**
 * Tout le SQL du module Entretien (rendez-vous, historique, listes proposées dans le formulaire).
 */
final class RendezVousRepository
{
    /** Noms lus par sous-requête (pas de jointure dans une liste triée : voir docs/architecture.md, Performance). */
    private const string SITE_NOM = '(SELECT s.nom FROM sites s WHERE s.id = r.site_id)';
    private const string MODELE_NOM = '(SELECT CONCAT(ma.nom, \' \', mo.nom) FROM modeles mo INNER JOIN marques ma ON ma.id = mo.marque_id WHERE mo.id = r.modele_id)';
    private const string ASSIGNE_NOM = '(SELECT u.nom FROM users u WHERE u.id = r.assigne_id)';

    private const string COLUMNS = 'r.*, ' . self::SITE_NOM . ' AS site_nom, ' . self::MODELE_NOM . ' AS modele_nom, '
        . self::ASSIGNE_NOM . ' AS assigne_nom';

    /** Jour du planning : créneau confirmé, sinon date souhaitée. */
    private const string JOUR = 'COALESCE(r.debut_confirme, r.date_souhaitee)';

    /**
     * Colonnes triables : identifiant de colonne côté interface → expression SQL (liste blanche).
     */
    public const array ORDER_COLUMNS = [
        'creneau' => self::JOUR,
        'client' => 'r.nom',
        'immatriculation' => 'r.immatriculation',
        'type' => 'r.type_intervention',
        'site' => self::SITE_NOM,
        'statut' => 'r.statut',
        'createdAt' => 'r.created_at',
    ];

    /** Champs écrits par create() / update() : clé des données validées → colonne. */
    private const array FIELDS = [
        'type' => 'type_intervention',
        'prenom' => 'prenom',
        'nom' => 'nom',
        'telephone' => 'telephone',
        'email' => 'email',
        'vehicule' => 'vehicule',
        'modele' => 'modele_id',
        'immatriculation' => 'immatriculation',
        'kilometrage' => 'kilometrage',
        'annee' => 'annee',
        'dateSouhaitee' => 'date_souhaitee',
        'heureSouhaitee' => 'heure_souhaitee',
        'debutConfirme' => 'debut_confirme',
        'dureeMinutes' => 'duree_minutes',
        'agence' => 'agence',
        'description' => 'description',
        'assigne' => 'assigne_id',
        'compteRendu' => 'compte_rendu',
        'montantFacture' => 'montant_facture',
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * @param array<string, mixed> $data données validées et complétées par EntretienService
     */
    public function create(string $siteId, array $data, StatutRendezVous $statut, ?string $leadId, string $consentementAt, ?string $userId): string
    {
        $id = Uuid::v7();
        $columns = ['id', 'site_id', 'statut', 'lead_id', 'consentement_at', 'created_by'];
        $params = [$id, $siteId, $statut->value, $leadId, $consentementAt, $userId];

        foreach (self::FIELDS as $key => $column) {
            $columns[] = $column;
            $params[] = $this->value($data[$key] ?? null);
        }

        $this->db->execute(
            'INSERT INTO rendez_vous (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
            $params,
        );

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(string $id, array $data): void
    {
        $sets = [];
        $params = [];

        foreach (self::FIELDS as $key => $column) {
            $sets[] = $column . ' = ?';
            $params[] = $this->value($data[$key] ?? null);
        }

        $params[] = $id;
        $this->db->execute('UPDATE rendez_vous SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public function updateStatut(string $id, StatutRendezVous $statut): void
    {
        $this->db->execute('UPDATE rendez_vous SET statut = ? WHERE id = ?', [$statut->value, $id]);
    }

    public function delete(string $id): void
    {
        $this->db->execute('DELETE FROM rendez_vous WHERE id = ?', [$id]);
    }

    public function find(string $id): ?RendezVous
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM rendez_vous r WHERE r.id = ?', [$id]);

        return $row === null ? null : RendezVous::fromRow($row);
    }

    /**
     * @param array<string, mixed> $filters données validées par EntretienSchema::filters()
     * @param list<string>|null    $siteIds sites visibles (null = tous)
     *
     * @return array{items: list<RendezVous>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        [$where, $params] = $this->sitesWhere($siteIds);

        if ($filters['statut'] instanceof StatutRendezVous) {
            $where[] = 'r.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if ($filters['type'] instanceof TypeIntervention) {
            $where[] = 'r.type_intervention = ?';
            $params[] = $filters['type']->value;
        }

        if (is_string($filters['site'])) {
            $where[] = 'r.site_id = ?';
            $params[] = $filters['site'];
        }

        if (is_string($filters['q'])) {
            // Nom, prénom, téléphone (enregistré sans séparateurs) ou immatriculation (sans espaces ni tirets)
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $compact = '%' . addcslashes((string) preg_replace('/[\s.\-]/u', '', $filters['q']), '%_\\') . '%';
            $where[] = "(r.nom LIKE ? OR r.prenom LIKE ? OR r.telephone LIKE ? OR REPLACE(REPLACE(r.immatriculation, ' ', ''), '-', '') LIKE ?)";
            $params = [...$params, $like, $like, $compact, $compact];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM rendez_vous r' . $whereSql, $params);

        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'creneau'] ?? self::JOUR;
        $direction = ($filters['ordre'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
        $orderBy = " ORDER BY {$column} {$direction}, r.id {$direction}";

        // « Jointure différée » : identifiants de la page d'abord, lignes complètes ensuite (voir LeadRepository).
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM rendez_vous r'
            . ' INNER JOIN (SELECT r.id FROM rendez_vous r' . $whereSql . $orderBy . ' LIMIT ? OFFSET ?) page ON page.id = r.id'
            . $orderBy,
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return [
            'items' => array_map(RendezVous::fromRow(...), $rows),
            'pagination' => $pagination->withTotal($total),
        ];
    }

    /**
     * Rendez-vous dont le jour (créneau confirmé, sinon date souhaitée) tombe entre $from inclus et $to exclu.
     * Les rendez-vous annulés ne sont pas au planning. Deux branches, chacune servie par son index.
     *
     * @param list<string>|null $siteIds
     *
     * @return list<RendezVous>
     */
    public function between(string $from, string $to, ?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->sitesWhere($siteIds);
        $where[] = 'r.statut <> ?';
        $params[] = StatutRendezVous::Annule->value;
        $where[] = '((r.debut_confirme >= ? AND r.debut_confirme < ?) OR (r.debut_confirme IS NULL AND r.date_souhaitee >= ? AND r.date_souhaitee < ?))';
        $params = [...$params, $from . ' 00:00:00', $to . ' 00:00:00', $from, $to];

        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM rendez_vous r WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . self::JOUR . ', r.heure_souhaitee, r.id',
            $params,
        );

        return array_map(RendezVous::fromRow(...), $rows);
    }

    /**
     * Rendez-vous créés à partir d'une demande (fiche de la demande).
     *
     * @param list<string>|null $siteIds
     *
     * @return list<RendezVous>
     */
    public function forLead(string $leadId, ?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->sitesWhere($siteIds);
        $where[] = 'r.lead_id = ?';
        $params[] = $leadId;

        return array_map(
            RendezVous::fromRow(...),
            $this->db->fetchAll('SELECT ' . self::COLUMNS . ' FROM rendez_vous r WHERE ' . implode(' AND ', $where) . ' ORDER BY r.created_at DESC', $params),
        );
    }

    /**
     * Rendez-vous de démonstration déjà créé (même immatriculation sur le même site) : rend entretien:seed idempotente.
     */
    public function existsWithImmatriculation(string $siteId, string $immatriculation): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM rendez_vous WHERE site_id = ? AND immatriculation = ? LIMIT 1', [$siteId, $immatriculation]) !== null;
    }

    // ---- Historique --------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $payload
     * @param string|null          $at      date de l'événement (défaut : maintenant, heure de PHP, jamais NOW() de MySQL)
     */
    public function addEvent(string $rendezVousId, ?string $userId, string $type, array $payload = [], ?string $at = null): void
    {
        $this->db->execute(
            'INSERT INTO rendez_vous_events (id, rendez_vous_id, user_id, type, payload, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [Uuid::v7(), $rendezVousId, $userId, $type, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $at ?? date('Y-m-d H:i:s')],
        );
    }

    /**
     * Historique d'un rendez-vous, du plus récent au plus ancien.
     *
     * @return list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}>
     */
    public function events(string $rendezVousId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT e.type, e.payload, e.created_at, u.nom AS auteur
             FROM rendez_vous_events e LEFT JOIN users u ON u.id = e.user_id
             WHERE e.rendez_vous_id = ? ORDER BY e.created_at DESC, e.id DESC',
            [$rendezVousId],
        );

        return array_map(static function (array $row): array {
            $payload = json_decode((string) ($row['payload'] ?? '{}'), true);

            return [
                'type' => (string) $row['type'],
                'payload' => is_array($payload) ? $payload : [],
                'auteur' => isset($row['auteur']) ? (string) $row['auteur'] : null,
                'created_at' => (string) $row['created_at'],
            ];
        }, $rows);
    }

    // ---- Listes proposées dans le formulaire -------------------------------------------------------------------------

    /**
     * Personnes à qui confier un rendez-vous : comptes actifs qui voient au moins un de ces sites
     * (administrateurs compris). null = tous les sites.
     *
     * @param list<string>|null $siteIds
     *
     * @return list<array{id: string, nom: string, role: string}>
     */
    public function assignableUsers(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        // Seuls les rôles qui gèrent l'atelier peuvent recevoir un rendez-vous (voir Policy).
        $roles = self::assignableRoles();
        $sql = 'SELECT u.id, u.nom, u.role FROM users u WHERE u.actif = 1 AND u.role IN (' . self::placeholders($roles) . ')';
        $params = $roles;

        if ($siteIds !== null) {
            $sql .= ' AND (u.role = ? OR EXISTS (SELECT 1 FROM user_sites us WHERE us.user_id = u.id AND us.site_id IN ('
                . self::placeholders($siteIds) . ')))';
            $params = [...$params, Role::SuperAdmin->value, ...$siteIds];
        }

        return array_map(
            static fn(array $row): array => ['id' => (string) $row['id'], 'nom' => (string) $row['nom'], 'role' => (string) $row['role']],
            $this->db->fetchAll($sql . ' ORDER BY u.nom', $params),
        );
    }

    public function userCanBeAssigned(string $userId, string $siteId): bool
    {
        $roles = self::assignableRoles();

        return $this->db->fetchValue(
            'SELECT 1 FROM users u WHERE u.id = ? AND u.actif = 1 AND u.role IN (' . self::placeholders($roles) . ')
               AND (u.role = ? OR EXISTS (SELECT 1 FROM user_sites us WHERE us.user_id = u.id AND us.site_id = ?))',
            [$userId, ...$roles, Role::SuperAdmin->value, $siteId],
        ) !== null;
    }

    /**
     * @return list<string>
     */
    private static function assignableRoles(): array
    {
        return array_values(array_map(
            static fn(Role $role): string => $role->value,
            array_filter(Role::cases(), static fn(Role $role): bool => $role->canManageEntretien()),
        ));
    }

    /**
     * @param list<string> $values
     */
    private static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    public function userName(?string $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $nom = $this->db->fetchValue('SELECT nom FROM users WHERE id = ?', [$userId]);

        return $nom === null ? null : (string) $nom;
    }

    /**
     * Modèles du catalogue des marques affichées par ces sites (null = tous), groupables par marque.
     *
     * @param list<string>|null $siteIds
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

    // ---- Outils ------------------------------------------------------------------------------------------------------

    /**
     * @param list<string>|null $siteIds
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function sitesWhere(?array $siteIds): array
    {
        if ($siteIds === null) {
            return [[], []];
        }

        return [['r.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')'], $siteIds];
    }

    private function value(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
