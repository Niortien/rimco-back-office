-- Lot 2 : prospects. Statuts détaillés, attribution, suivi des contacts, doublons, essais, notifications internes.

ALTER TABLE leads
    ADD COLUMN assigne_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER statut,
    ADD COLUMN attribue_at DATETIME NULL AFTER assigne_id,
    ADD COLUMN prochaine_action VARCHAR(160) NULL AFTER consentement_at,
    ADD COLUMN prochaine_action_le DATETIME NULL AFTER prochaine_action,
    ADD COLUMN dernier_contact_at DATETIME NULL AFTER prochaine_action_le,
    ADD COLUMN motif_perte VARCHAR(30) NULL AFTER dernier_contact_at,
    ADD COLUMN doublon_de CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER motif_perte,
    ADD KEY idx_leads_assigne (assigne_id, created_at),
    ADD KEY idx_leads_site_tel (site_id, telephone, created_at),
    ADD KEY idx_leads_prochaine_action (prochaine_action_le),
    ADD CONSTRAINT fk_leads_assigne FOREIGN KEY (assigne_id) REFERENCES users (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_leads_doublon FOREIGN KEY (doublon_de) REFERENCES leads (id) ON DELETE SET NULL;

-- Correspondance des anciens statuts (audit phase 0, §7)
UPDATE leads SET statut = 'ESSAI_PLANIFIE' WHERE statut = 'RDV_FIXE' AND type = 'ESSAI';
UPDATE leads SET statut = 'QUALIFIE' WHERE statut = 'RDV_FIXE';
UPDATE leads SET statut = 'CONVERTI' WHERE statut = 'GAGNE';
UPDATE leads SET motif_perte = 'NON_RENSEIGNE' WHERE statut = 'PERDU' AND motif_perte IS NULL;

-- Tentatives de contact (appel, WhatsApp, e-mail…) et leur résultat
CREATE TABLE lead_activities (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    lead_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    canal VARCHAR(20) NOT NULL,
    resultat VARCHAR(20) NOT NULL,
    note VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead_activities_lead (lead_id, created_at),
    CONSTRAINT fk_lead_activities_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
    CONSTRAINT fk_lead_activities_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Règles d'attribution automatique : la première règle active qui correspond (priorité croissante) s'applique.
-- FIXE : toujours le même commercial ; TOURNIQUET : chacun son tour parmi les commerciaux actifs du site.
CREATE TABLE assignment_rules (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    type VARCHAR(20) NULL,
    agence VARCHAR(120) NULL,
    mode VARCHAR(12) NOT NULL,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    priorite SMALLINT NOT NULL DEFAULT 100,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    dernier_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_assignment_rules_site (site_id, actif, priorite),
    CONSTRAINT fk_assignment_rules_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE,
    CONSTRAINT fk_assignment_rules_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_assignment_rules_dernier FOREIGN KEY (dernier_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Essais routiers : créés « à confirmer » ; seul un utilisateur peut les confirmer (jamais l'API publique).
CREATE TABLE test_drives (
    -- Un essai par demande : la demande sert d'identifiant.
    lead_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    modele VARCHAR(120) NULL,
    date_souhaitee DATE NULL,
    date_prevue DATETIME NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'A_CONFIRMER',
    confirme_par CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    confirme_at DATETIME NULL,
    note VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_test_drives_site_date (site_id, date_prevue),
    CONSTRAINT fk_test_drives_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
    CONSTRAINT fk_test_drives_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT,
    CONSTRAINT fk_test_drives_user FOREIGN KEY (confirme_par) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Essais des demandes d'essai déjà reçues (à confirmer, comme les nouvelles)
INSERT INTO test_drives (lead_id, site_id, modele, date_souhaitee)
SELECT l.id, l.site_id, l.modele, l.date_souhaitee FROM leads l WHERE l.type = 'ESSAI';

-- Notifications internes (aucune coordonnée de client dans le titre)
CREATE TABLE notifications (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    type VARCHAR(30) NOT NULL,
    titre VARCHAR(160) NOT NULL,
    lien VARCHAR(255) NULL,
    lu_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user (user_id, lu_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
