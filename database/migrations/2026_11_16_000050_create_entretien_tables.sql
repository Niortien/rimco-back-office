-- Module Entretien : rendez-vous d'atelier (révision, vidange, diagnostic, carrosserie, garantie, rappel…) et leur suivi.
-- Un rendez-vous appartient à UN site (celui dont le formulaire l'a reçu, ou choisi dans le back-office).
-- Jour du planning : date du créneau confirmé, sinon date souhaitée par le client.
-- Dates en heure d'Abidjan (UTC+0, comme le reste de la base).

CREATE TABLE rendez_vous (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'DEMANDE',
    type_intervention VARCHAR(20) NOT NULL,
    -- Client
    prenom VARCHAR(80) NOT NULL,
    nom VARCHAR(80) NOT NULL,
    telephone VARCHAR(20) NOT NULL,
    email VARCHAR(190) NULL,
    -- Véhicule : texte libre (tout véhicule est accepté à l'atelier) + modèle du catalogue facultatif
    vehicule VARCHAR(120) NULL,
    modele_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    immatriculation VARCHAR(20) NULL,
    kilometrage INT UNSIGNED NULL,
    annee SMALLINT UNSIGNED NULL,
    -- Souhait du client, puis créneau confirmé par l'atelier
    date_souhaitee DATE NULL,
    heure_souhaitee CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL,
    debut_confirme DATETIME NULL,
    duree_minutes SMALLINT UNSIGNED NULL,
    agence VARCHAR(120) NULL,
    description TEXT NULL,
    -- Suivi
    assigne_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    compte_rendu TEXT NULL,
    montant_facture BIGINT UNSIGNED NULL,
    lead_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    -- Preuve du consentement (loi ivoirienne n° 2013-450 sur les données personnelles)
    consentement_at DATETIME NOT NULL,
    created_by CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Planning de la semaine : créneaux confirmés, et demandes encore sans créneau par date souhaitée
    KEY idx_rdv_debut (debut_confirme),
    KEY idx_rdv_date_souhaitee (date_souhaitee),
    -- Liste : par site, par date de création, recherche par début de nom, téléphone ou immatriculation
    KEY idx_rdv_site_statut (site_id, statut),
    KEY idx_rdv_created (created_at),
    KEY idx_rdv_nom (nom),
    KEY idx_rdv_telephone (telephone),
    KEY idx_rdv_immatriculation (immatriculation),
    KEY idx_rdv_lead (lead_id),
    KEY idx_rdv_modele (modele_id),
    KEY idx_rdv_assigne (assigne_id),
    CONSTRAINT fk_rdv_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT,
    CONSTRAINT fk_rdv_modele FOREIGN KEY (modele_id) REFERENCES modeles (id) ON DELETE SET NULL,
    CONSTRAINT fk_rdv_assigne FOREIGN KEY (assigne_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_rdv_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE SET NULL,
    CONSTRAINT fk_rdv_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique de chaque rendez-vous (création, statut + note, assignation, reprogrammation, compte rendu, note)
CREATE TABLE rendez_vous_events (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    rendez_vous_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    type VARCHAR(30) NOT NULL,
    payload TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rdv_events_rdv_date (rendez_vous_id, created_at),
    CONSTRAINT fk_rdv_events_rdv FOREIGN KEY (rendez_vous_id) REFERENCES rendez_vous (id) ON DELETE CASCADE,
    CONSTRAINT fk_rdv_events_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
