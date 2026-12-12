<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Database;

/**
 * Accès base des données de démonstration (commandes `demo:seed` et `demo:purge`).
 * Les demandes de démonstration se reconnaissent à `utm_source = 'demo'`.
 */
final class DemoDataRepository
{
    public const string MARKER = 'demo';

    public function __construct(private readonly Database $db) {}

    /**
     * @param array{id: string, site_id: string, type: string, statut: string, prenom: string, nom: string, telephone: string,
     *     email: ?string, modele: string, agence: string, message: string, date_souhaitee: ?string, created_at: string} $lead
     */
    public function insert(array $lead): void
    {
        $this->db->execute(
            'INSERT INTO leads (id, site_id, type, statut, prenom, nom, telephone, email, modele, agence, message,
                date_souhaitee, utm_source, utm_medium, consentement_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $lead['id'], $lead['site_id'], $lead['type'], $lead['statut'], $lead['prenom'], $lead['nom'],
                $lead['telephone'], $lead['email'], $lead['modele'], $lead['agence'], $lead['message'],
                $lead['date_souhaitee'], self::MARKER, 'seed', $lead['created_at'], $lead['created_at'],
            ],
        );
    }

    /**
     * Supprime uniquement les demandes de démonstration (leur historique part avec elles : ON DELETE CASCADE).
     */
    public function purge(): int
    {
        return $this->db->execute('DELETE FROM leads WHERE utm_source = ?', [self::MARKER]);
    }
}
