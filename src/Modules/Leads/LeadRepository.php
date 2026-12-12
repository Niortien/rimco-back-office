<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Database;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;
use App\Shared\Pagination;
use App\Shared\Uuid;

final class LeadRepository
{
    /**
     * Nom du site lu par sous-requête (accès direct par clé primaire) plutôt que par jointure :
     * avec une jointure, MariaDB/MySQL n'utilise plus l'index de tri et trie toute la table à chaque page
     * (mesuré : 667 ms → 1,4 ms pour la page 1 sur 50 000 demandes).
     */
    public const string SITE_NOM = '(SELECT s.nom FROM sites s WHERE s.id = l.site_id)';

    private const string SELECT = 'SELECT l.*, ' . self::SITE_NOM . ' AS site_nom FROM leads l';

    /**
     * Colonnes triables : identifiant de colonne côté interface → colonne SQL.
     * Seules ces valeurs peuvent finir dans ORDER BY (liste blanche, aucune injection possible).
     */
    public const array ORDER_COLUMNS = [
        'createdAt' => 'l.created_at',
        'client' => 'l.nom',
        'type' => 'l.type',
        'site' => self::SITE_NOM,
        'statut' => 'l.statut',
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * @param array<string, mixed> $data données validées par LeadSchema::create()
     */
    public function create(string $siteId, array $data): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO leads (id, site_id, type, statut, prenom, nom, telephone, email, modele, agence, message,
                date_souhaitee, utm_source, utm_medium, utm_campaign, consentement_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $id,
                $siteId,
                $data['type'] instanceof TypeLead ? $data['type']->value : null,
                StatutLead::Nouveau->value,
                $data['prenom'],
                $data['nom'],
                $data['telephone'],
                $data['email'],
                $data['modele'],
                $data['agence'],
                $data['message'],
                $data['dateSouhaitee'],
                $data['utmSource'],
                $data['utmMedium'],
                $data['utmCampaign'],
            ],
        );

        return $id;
    }

    public function find(string $id): ?Lead
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE l.id = ?', [$id]);

        return $row === null ? null : Lead::fromRow($row);
    }

    /**
     * @param array<string, mixed> $filters données validées par LeadSchema::filters()
     * @param list<string>|null    $siteIds sites visibles (null = tous)
     *
     * @return array{items: list<Lead>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = 'l.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';
            $params = [...$params, ...$siteIds];
        }

        if ($filters['statut'] instanceof StatutLead) {
            $where[] = 'l.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if ($filters['type'] instanceof TypeLead) {
            $where[] = 'l.type = ?';
            $params[] = $filters['type']->value;
        }

        if (is_string($filters['site'])) {
            $where[] = 'l.site_id = ?';
            $params[] = $filters['site'];
        }

        if (is_string($filters['q'])) {
            $where[] = '(l.nom LIKE ? OR l.prenom LIKE ? OR l.telephone LIKE ? OR l.email LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like, $like, $like];
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        // Aucune jointure : chaque demande a forcément un site (clé étrangère ON DELETE RESTRICT).
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM leads l' . $whereSql, $params);

        $column = self::ORDER_COLUMNS[$filters['tri'] ?? 'createdAt'] ?? 'l.created_at';
        $direction = ($filters['ordre'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
        $orderBy = " ORDER BY {$column} {$direction}, l.id {$direction}";

        // Recherche « contient » : aucun index ne peut servir le LIKE '%…%'. Parcourir l'index de date en ordre
        // reviendrait à lire toute la table au hasard ; mieux vaut un seul parcours puis un tri des quelques résultats.
        $hint = is_string($filters['q']) ? ' IGNORE INDEX FOR ORDER BY (idx_leads_created_at)' : '';

        // « Jointure différée » : la sous-requête ne lit que des index pour trouver les 25 identifiants de la page
        // (rapide même à la page 200), puis on charge les lignes complètes de ces 25 demandes seulement.
        $rows = $this->db->fetchAll(
            'SELECT l.*, ' . self::SITE_NOM . ' AS site_nom FROM leads l'
            . ' INNER JOIN (SELECT l.id FROM leads l' . $hint . $whereSql . $orderBy . ' LIMIT ? OFFSET ?) page ON page.id = l.id'
            . $orderBy,
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return [
            'items' => array_map(Lead::fromRow(...), $rows),
            'pagination' => $pagination->withTotal($total),
        ];
    }

    public function updateStatut(string $id, StatutLead $statut): void
    {
        $this->db->execute('UPDATE leads SET statut = ? WHERE id = ?', [$statut->value, $id]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function addEvent(string $leadId, ?string $userId, string $type, array $payload = []): void
    {
        $this->db->execute(
            'INSERT INTO lead_events (id, lead_id, user_id, type, payload) VALUES (?, ?, ?, ?, ?)',
            [Uuid::v7(), $leadId, $userId, $type, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
        );
    }

    /**
     * Historique d'une demande, du plus récent au plus ancien.
     *
     * @return list<array{type: string, payload: array<string, mixed>, auteur: ?string, created_at: string}>
     */
    public function events(string $leadId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT e.type, e.payload, e.created_at, u.nom AS auteur
             FROM lead_events e LEFT JOIN users u ON u.id = e.user_id
             WHERE e.lead_id = ? ORDER BY e.created_at DESC, e.id DESC',
            [$leadId],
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
}
