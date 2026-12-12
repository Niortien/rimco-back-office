-- Catalogue véhicules : marques, liaison aux sites, modèles, galerie photos, versions (finitions).
-- Identifiants : UUID v7 en CHAR(36) ASCII. Slugs en ASCII binaire (comparaison exacte, adresses des sites).
-- Le « prix à partir de » d'un modèle n'est PAS stocké : il se calcule (MIN des versions actives).

CREATE TABLE marques (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    nom VARCHAR(80) NOT NULL,
    logo_media_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    description TEXT NULL,
    ordre INT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_marques_slug (slug),
    KEY idx_marques_ordre (ordre, nom),
    CONSTRAINT fk_marques_logo FOREIGN KEY (logo_media_id) REFERENCES media (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Marques affichées par chaque site (rimco-motors.com : toutes ; kia-ci.com : Kia…)
CREATE TABLE site_marques (
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    marque_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (site_id, marque_id),
    KEY idx_site_marques_marque (marque_id),
    CONSTRAINT fk_site_marques_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE,
    CONSTRAINT fk_site_marques_marque FOREIGN KEY (marque_id) REFERENCES marques (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE modeles (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    marque_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    nom VARCHAR(80) NOT NULL,
    categorie VARCHAR(20) NOT NULL,
    accroche VARCHAR(160) NULL,
    description TEXT NULL,
    image_media_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'BROUILLON',
    ordre INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Adresse d'un modèle sur un site : /<marque>/<modele>, unique par marque
    UNIQUE KEY uq_modeles_marque_slug (marque_id, slug),
    -- API des sites : modèles publiés d'une marque, dans l'ordre choisi
    KEY idx_modeles_marque_statut_ordre (marque_id, statut, ordre),
    -- Back-office : liste filtrée par statut, la plus récemment modifiée d'abord
    KEY idx_modeles_statut_date (statut, updated_at),
    CONSTRAINT fk_modeles_marque FOREIGN KEY (marque_id) REFERENCES marques (id) ON DELETE RESTRICT,
    CONSTRAINT fk_modeles_image FOREIGN KEY (image_media_id) REFERENCES media (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Galerie photos d'un modèle (images de la médiathèque, dans l'ordre d'affichage)
CREATE TABLE modele_medias (
    modele_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    media_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ordre INT NOT NULL DEFAULT 0,
    PRIMARY KEY (modele_id, media_id),
    KEY idx_modele_medias_ordre (modele_id, ordre),
    KEY idx_modele_medias_media (media_id),
    CONSTRAINT fk_modele_medias_modele FOREIGN KEY (modele_id) REFERENCES modeles (id) ON DELETE CASCADE,
    CONSTRAINT fk_modele_medias_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versions (finitions) d'un modèle. prix en FCFA (XOF, sans décimales) ; NULL = « prix sur demande ».
CREATE TABLE versions (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    modele_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    nom VARCHAR(120) NOT NULL,
    prix BIGINT UNSIGNED NULL,
    carburant VARCHAR(20) NOT NULL,
    boite VARCHAR(20) NOT NULL,
    motorisation VARCHAR(120) NULL,
    puissance_ch SMALLINT UNSIGNED NULL,
    places TINYINT UNSIGNED NULL,
    -- Une ligne par équipement
    equipements TEXT NULL,
    ordre INT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Versions actives d'un lot de modèles (fiche, prix « à partir de » calculé par GROUP BY)
    KEY idx_versions_modele_actif (modele_id, actif, prix),
    CONSTRAINT fk_versions_modele FOREIGN KEY (modele_id) REFERENCES modeles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
