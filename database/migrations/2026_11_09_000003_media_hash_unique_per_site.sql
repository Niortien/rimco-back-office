-- Une même image (même empreinte) peut appartenir à plusieurs sites : chaque site a sa propre fiche
-- (texte alternatif, nom d'origine), les fichiers WebP sur le disque restent partagés.
-- Avant : l'empreinte était unique pour toute la base, et envoyer une image déjà présente pour un autre site
-- renvoyait la fiche de cet autre site (fuite de son texte alternatif, image jamais rattachée au bon site).

ALTER TABLE media DROP INDEX uq_media_hash;

-- Unique par site. Les images partagées (site_id NULL) ne sont pas couvertes par l'unicité MySQL :
-- deux envois simultanés de la même image partagée créeraient deux fiches, sans autre conséquence.
ALTER TABLE media ADD UNIQUE KEY uq_media_site_hash (site_id, hash);
