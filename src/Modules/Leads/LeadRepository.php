<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Core\Database;
use App\Shared\Enums\MotifPerte;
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

    /** Nom du commercial attribué, lu de la même façon (accès par clé primaire). */
    public const string ASSIGNE_NOM = '(SELECT u.nom FROM users u WHERE u.id = l.assigne_id)';

    private const string COLUMNS = 'l.*, ' . self::SITE_NOM . ' AS site_nom, ' . self::ASSIGNE_NOM . ' AS assigne_nom';

    private const string SELECT = 'SELECT ' . self::COLUMNS . ' FROM leads l';

    /** Plafond d'un export CSV (au-delà, il faut filtrer). */
    public const int EXPORT_MAX = 5000;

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
        'assigne' => self::ASSIGNE_NOM,
    ];

    public function __construct(private readonly Database $db) {}

    /**
     * @param array<string, mixed> $data données validées par LeadSchema::create()
     */
    public function create(string $siteId, array $data, ?string $doublonDe = null): string
    {
        $id = Uuid::v7();

        $this->db->execute(
            'INSERT INTO leads (id, site_id, type, statut, prenom, nom, telephone, email, modele, agence, message,
                date_souhaitee, utm_source, utm_medium, utm_campaign, consentement_at, doublon_de)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)',
            [
                $id,
                $siteId,
                $data['type'] instanceof TypeLead ? $data['type']->value : null,
                StatutLead::Nouveau->value,
                $data['prenom'],
                $data['nom'],
                Telephone::normalize((string) $data['telephone']),
                $data['email'],
                $data['modele'],
                $data['agence'],
                $data['message'],
                $data['dateSouhaitee'],
                $data['utmSource'],
                $data['utmMedium'],
                $data['utmCampaign'],
                $doublonDe,
            ],
        );

        return $id;
    }

    /**
     * Demande la plus récente du même numéro sur le même site depuis $since (doublon signalé, jamais bloqué).
     */
    public function findRecentByPhone(string $siteId, string $telephone, string $since): ?string
    {
        $variants = Telephone::variants($telephone);
        $id = $this->db->fetchValue(
            'SELECT id FROM leads WHERE site_id = ? AND telephone IN (' . implode(',', array_fill(0, count($variants), '?')) . ')
             AND created_at >= ? ORDER BY created_at DESC, id DESC LIMIT 1',
            [$siteId, ...$variants, $since],
        );

        return is_string($id) ? $id : null;
    }

    /**
     * Même formulaire envoyé deux fois (double clic, réseau lent) : même site, numéro, type et message depuis $since.
     */
    public function findIdentical(string $siteId, string $telephone, string $type, ?string $message, string $since): ?string
    {
        $id = $this->db->fetchValue(
            'SELECT id FROM leads WHERE site_id = ? AND telephone = ? AND type = ? AND (message <=> ?) AND created_at >= ?
             ORDER BY created_at DESC, id DESC LIMIT 1',
            [$siteId, Telephone::normalize($telephone), $type, $message, $since],
        );

        return is_string($id) ? $id : null;
    }

    public function find(string $id): ?Lead
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE l.id = ?', [$id]);

        return $row === null ? null : Lead::fromRow($row);
    }

    /**
     * @param array<string, mixed> $filters données validées par LeadSchema::filters()
     * @param list<string>|null    $siteIds   sites visibles (null = tous)
     * @param string|null          $ownerId   si renseigné : seulement les demandes attribuées à cet utilisateur
     *
     * @return array{items: list<Lead>, pagination: Pagination}
     */
    public function paginate(array $filters, ?array $siteIds, Pagination $pagination, ?string $ownerId = null): array
    {
        if ($siteIds === []) {
            return ['items' => [], 'pagination' => $pagination->withTotal(0)];
        }

        [$where, $params] = $this->conditions($filters, $siteIds, $ownerId);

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
            'SELECT ' . self::COLUMNS . ' FROM leads l'
            . ' INNER JOIN (SELECT l.id FROM leads l' . $hint . $whereSql . $orderBy . ' LIMIT ? OFFSET ?) page ON page.id = l.id'
            . $orderBy,
            [...$params, $pagination->limit, $pagination->offset()],
        );

        return [
            'items' => array_map(Lead::fromRow(...), $rows),
            'pagination' => $pagination->withTotal($total),
        ];
    }

    /**
     * Conditions SQL communes à la liste et à l'export.
     *
     * @param array<string, mixed> $filters
     * @param list<string>|null    $siteIds
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function conditions(array $filters, ?array $siteIds, ?string $ownerId): array
    {
        $where = [];
        $params = [];

        if ($siteIds !== null) {
            $where[] = 'l.site_id IN (' . implode(',', array_fill(0, count($siteIds), '?')) . ')';
            $params = [...$params, ...$siteIds];
        }

        if ($ownerId !== null) {
            $where[] = 'l.assigne_id = ?';
            $params[] = $ownerId;
        }

        if (($filters['statut'] ?? null) instanceof StatutLead) {
            $where[] = 'l.statut = ?';
            $params[] = $filters['statut']->value;
        }

        if (($filters['type'] ?? null) instanceof TypeLead) {
            $where[] = 'l.type = ?';
            $params[] = $filters['type']->value;
        }

        if (is_string($filters['site'] ?? null)) {
            $where[] = 'l.site_id = ?';
            $params[] = $filters['site'];
        }

        $assigne = $filters['assigne'] ?? null;

        if ($assigne === 'aucun') {
            $where[] = 'l.assigne_id IS NULL';
        } elseif (is_string($assigne) && $assigne !== '') {
            $where[] = 'l.assigne_id = ?';
            $params[] = $assigne;
        }

        if (($filters['relance'] ?? null) === 'retard') {
            $where[] = "l.prochaine_action_le < NOW() AND l.statut NOT IN ('CONVERTI', 'PERDU')";
        }

        if (is_string($filters['q'] ?? null)) {
            $where[] = '(l.nom LIKE ? OR l.prenom LIKE ? OR l.telephone LIKE ? OR l.email LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params = [...$params, $like, $like, $like, $like];
        }

        return [$where, $params];
    }

    /**
     * Lignes d'un export CSV (au plus EXPORT_MAX + 1 : la ligne en trop signale un dépassement).
     *
     * @param array<string, mixed> $filters
     * @param list<string>|null    $siteIds
     *
     * @return list<Lead>
     */
    public function forExport(array $filters, ?array $siteIds, ?string $ownerId): array
    {
        if ($siteIds === []) {
            return [];
        }

        [$where, $params] = $this->conditions($filters, $siteIds, $ownerId);
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $rows = $this->db->fetchAll(
            self::SELECT . $whereSql . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (self::EXPORT_MAX + 1),
            $params,
        );

        return array_map(Lead::fromRow(...), $rows);
    }

    public function updateStatut(string $id, StatutLead $statut, ?MotifPerte $motif = null): void
    {
        $this->db->execute(
            'UPDATE leads SET statut = ?, motif_perte = ? WHERE id = ?',
            [$statut->value, $statut === StatutLead::Perdu ? $motif?->value : null, $id],
        );
    }

    public function assign(string $id, ?string $userId): void
    {
        $this->db->execute(
            'UPDATE leads SET assigne_id = ?, attribue_at = IF(? IS NULL, NULL, NOW()) WHERE id = ?',
            [$userId, $userId, $id],
        );
    }

    public function updateNextAction(string $id, ?string $action, ?string $at): void
    {
        $this->db->execute(
            'UPDATE leads SET prochaine_action = ?, prochaine_action_le = ? WHERE id = ?',
            [$action, $at, $id],
        );
    }

    public function addActivity(string $leadId, string $userId, CanalContact $canal, ResultatContact $resultat, ?string $note): void
    {
        $this->db->execute(
            'INSERT INTO lead_activities (id, lead_id, user_id, canal, resultat, note) VALUES (?, ?, ?, ?, ?, ?)',
            [Uuid::v7(), $leadId, $userId, $canal->value, $resultat->value, $note],
        );
        $this->db->execute('UPDATE leads SET dernier_contact_at = NOW() WHERE id = ?', [$leadId]);
    }

    /**
     * @return list<array{canal: CanalContact, resultat: ResultatContact, note: ?string, auteur: ?string, created_at: string}>
     */
    public function activities(string $leadId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT a.canal, a.resultat, a.note, a.created_at, u.nom AS auteur
             FROM lead_activities a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.lead_id = ? ORDER BY a.created_at DESC, a.id DESC',
            [$leadId],
        );

        return array_map(static fn(array $row): array => [
            'canal' => CanalContact::from((string) $row['canal']),
            'resultat' => ResultatContact::from((string) $row['resultat']),
            'note' => isset($row['note']) ? (string) $row['note'] : null,
            'auteur' => isset($row['auteur']) ? (string) $row['auteur'] : null,
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }

    public function createTestDrive(string $leadId, string $siteId, ?string $modele, ?string $dateSouhaitee): void
    {
        $this->db->execute(
            'INSERT INTO test_drives (lead_id, site_id, modele, date_souhaitee, statut) VALUES (?, ?, ?, ?, ?)',
            [$leadId, $siteId, $modele, $dateSouhaitee, StatutEssai::AConfirmer->value],
        );
    }

    public function findTestDrive(string $leadId): ?TestDrive
    {
        $row = $this->db->fetchOne(
            'SELECT t.*, u.nom AS confirme_par_nom FROM test_drives t LEFT JOIN users u ON u.id = t.confirme_par WHERE t.lead_id = ?',
            [$leadId],
        );

        return $row === null ? null : TestDrive::fromRow($row);
    }

    public function updateTestDrive(string $leadId, StatutEssai $statut, ?string $datePrevue, ?string $note, ?string $confirmePar): void
    {
        $this->db->execute(
            'UPDATE test_drives SET statut = ?, date_prevue = COALESCE(?, date_prevue), note = COALESCE(?, note),
                confirme_par = COALESCE(?, confirme_par), confirme_at = IF(? IS NULL, confirme_at, NOW())
             WHERE lead_id = ?',
            [$statut->value, $datePrevue, $note, $confirmePar, $confirmePar, $leadId],
        );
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
