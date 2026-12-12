-- Annule 2026_12_12_000002_prospects.sql. Attributions, contacts, essais, règles et notifications sont perdus.
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS test_drives;
DROP TABLE IF EXISTS assignment_rules;
DROP TABLE IF EXISTS lead_activities;

-- Retour aux 5 anciens statuts
UPDATE leads SET statut = 'NOUVEAU' WHERE statut IN ('ATTRIBUE', 'A_RAPPELER');
UPDATE leads SET statut = 'RDV_FIXE' WHERE statut IN ('QUALIFIE', 'ESSAI_PLANIFIE', 'ESSAI_REALISE', 'DEVIS_ENVOYE', 'NEGOCIATION');
UPDATE leads SET statut = 'GAGNE' WHERE statut = 'CONVERTI';
-- Types ajoutés au lot 2 : RAPPEL et B2B n'existaient pas
UPDATE leads SET type = 'CONTACT' WHERE type IN ('RAPPEL', 'B2B');

ALTER TABLE leads
    DROP FOREIGN KEY fk_leads_doublon,
    DROP FOREIGN KEY fk_leads_assigne,
    DROP KEY idx_leads_prochaine_action,
    DROP KEY idx_leads_site_tel,
    DROP KEY idx_leads_assigne,
    DROP COLUMN doublon_de,
    DROP COLUMN motif_perte,
    DROP COLUMN dernier_contact_at,
    DROP COLUMN prochaine_action_le,
    DROP COLUMN prochaine_action,
    DROP COLUMN attribue_at,
    DROP COLUMN assigne_id;
