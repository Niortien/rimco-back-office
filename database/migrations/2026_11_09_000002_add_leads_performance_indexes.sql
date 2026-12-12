-- Index de performance sur les demandes (mesurés sur 50 000 demandes, voir docs/architecture.md § Performance).
-- Les demandes sont peu écrites (un formulaire de site à la fois) et très lues : ces index coûtent peu.

-- Liste filtrée par statut triée par date, et « dernières demandes Nouveau » du tableau de bord
CREATE INDEX idx_leads_statut_date ON leads (statut, created_at);

-- Liste d'un utilisateur limité à ses sites, triée par date
CREATE INDEX idx_leads_site_date ON leads (site_id, created_at);

-- Calendrier de la semaine (date souhaitée)
CREATE INDEX idx_leads_date_souhaitee ON leads (date_souhaitee);

-- Liste triée par client (nom)
CREATE INDEX idx_leads_nom ON leads (nom);
