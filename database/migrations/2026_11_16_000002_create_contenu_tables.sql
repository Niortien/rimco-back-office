-- Contenu éditorial des sites : actualités / promotions / événements / conseils (articles) et pages fixes.
-- Un article ou une page appartient à UN site (slug unique par site). Pour reprendre un article sur un autre
-- site, le back-office le duplique (brouillon indépendant) : chaque site garde ses adresses et ses droits.
-- Le corps est du Markdown restreint (texte source) ; le HTML sûr est généré à la lecture, jamais stocké.
-- Dates en heure d'Abidjan (UTC+0, comme le reste de la base), comparées à l'heure fournie par PHP.

CREATE TABLE articles (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    type VARCHAR(20) NOT NULL,
    titre VARCHAR(160) NOT NULL,
    slug VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chapo VARCHAR(400) NULL,
    corps MEDIUMTEXT NULL,
    image_media_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'BROUILLON',
    -- Date de publication : dans le futur = article planifié (invisible pour l'API avant cette date)
    publie_le DATETIME NULL,
    -- Date de fin (promotion, événement) : invisible pour l'API à partir de cette date
    fin_le DATETIME NULL,
    -- Promotion d'un véhicule : modèle du catalogue (le lien saute si le modèle est supprimé)
    modele_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    auteur_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_articles_site_slug (site_id, slug),
    -- API des sites : articles publiés d'un site, les plus récents d'abord (avec ou sans filtre de type)
    KEY idx_articles_site_statut_date (site_id, statut, publie_le),
    KEY idx_articles_site_type_statut_date (site_id, type, statut, publie_le),
    -- Back-office : liste la plus récemment modifiée d'abord
    KEY idx_articles_updated (updated_at),
    KEY idx_articles_modele (modele_id),
    CONSTRAINT fk_articles_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT,
    CONSTRAINT fk_articles_image FOREIGN KEY (image_media_id) REFERENCES media (id) ON DELETE SET NULL,
    CONSTRAINT fk_articles_modele FOREIGN KEY (modele_id) REFERENCES modeles (id) ON DELETE SET NULL,
    CONSTRAINT fk_articles_auteur FOREIGN KEY (auteur_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pages fixes d'un site (à propos, services, location, mentions légales…)
CREATE TABLE pages (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    site_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    slug VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    titre VARCHAR(160) NOT NULL,
    corps MEDIUMTEXT NULL,
    seo_titre VARCHAR(70) NULL,
    meta_description VARCHAR(160) NULL,
    image_media_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'BROUILLON',
    ordre INT NOT NULL DEFAULT 0,
    auteur_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pages_site_slug (site_id, slug),
    -- API des sites : pages publiées d'un site, dans l'ordre choisi
    KEY idx_pages_site_statut_ordre (site_id, statut, ordre),
    CONSTRAINT fk_pages_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT,
    CONSTRAINT fk_pages_image FOREIGN KEY (image_media_id) REFERENCES media (id) ON DELETE SET NULL,
    CONSTRAINT fk_pages_auteur FOREIGN KEY (auteur_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
