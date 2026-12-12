-- Tables de base du back-office partagé.
-- Identifiants : UUID v7 (générés en PHP, voir src/Shared/Uuid.php), stockés en CHAR(36) ASCII.
-- Dates en UTC+0 (Africa/Abidjan = UTC, sans heure d'été).

CREATE TABLE sites (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    nom VARCHAR(120) NOT NULL,
    domaine VARCHAR(190) NOT NULL,
    api_key_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sites_code (code),
    UNIQUE KEY uq_sites_api_key_hash (api_key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    nom VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sites attribués à chaque utilisateur (un administrateur voit tout, sans ligne ici)
CREATE TABLE user_sites (
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (user_id, site_id),
    KEY idx_user_sites_site (site_id),
    CONSTRAINT fk_user_sites_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_sites_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes reçues des formulaires de tous les sites
CREATE TABLE leads (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    type VARCHAR(20) NOT NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'NOUVEAU',
    prenom VARCHAR(80) NOT NULL,
    nom VARCHAR(80) NOT NULL,
    telephone VARCHAR(20) NOT NULL,
    email VARCHAR(190) NULL,
    modele VARCHAR(120) NULL,
    agence VARCHAR(120) NULL,
    message TEXT NULL,
    date_souhaitee DATE NULL,
    utm_source VARCHAR(100) NULL,
    utm_medium VARCHAR(100) NULL,
    utm_campaign VARCHAR(100) NULL,
    -- Preuve du consentement à être recontacté (loi ivoirienne n° 2013-450 sur les données personnelles)
    consentement_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_leads_site_statut_date (site_id, statut, created_at),
    KEY idx_leads_created_at (created_at),
    KEY idx_leads_type (type),
    KEY idx_leads_telephone (telephone),
    CONSTRAINT fk_leads_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique de chaque demande (création, changements de statut, notes)
CREATE TABLE lead_events (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    lead_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    type VARCHAR(30) NOT NULL,
    payload TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead_events_lead_date (lead_id, created_at),
    CONSTRAINT fk_lead_events_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
    CONSTRAINT fk_lead_events_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Médiathèque partagée (fichiers WebP dans public/media/<2 car.>/<hash>/<largeur>.webp)
CREATE TABLE media (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime VARCHAR(40) NOT NULL,
    width INT UNSIGNED NOT NULL,
    height INT UNSIGNED NOT NULL,
    variants VARCHAR(255) NOT NULL,
    lqip TEXT NOT NULL,
    alt VARCHAR(200) NULL,
    original_name VARCHAR(190) NOT NULL,
    uploaded_by CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_media_hash (hash),
    KEY idx_media_site_date (site_id, created_at),
    CONSTRAINT fk_media_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE SET NULL,
    CONSTRAINT fk_media_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
