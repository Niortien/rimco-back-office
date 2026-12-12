# Audit Phase 0 : back-office multi-marques RIMCO

Date : 12 décembre 2026. Aucun code n'a été modifié pendant cet audit.

## 1. Architecture détectée

- Back-office **PHP sans framework**, écrit à la main : `Kernel` → pipeline de middlewares → `Router` → contrôleur → service → repository (PDO). Vues PHP rendues côté serveur, JavaScript natif.
- Découpage par modules dans `src/Modules/*` : Leads, Catalogue, Contenu, Media, Entretien, Dashboard, Sites, Users, ApiDocs. Chaque module = Schema (validation) + Service (règles) + Repository (SQL) + Access (droits) + vues.
- Deux surfaces :
  - **Interface d'administration** (`routes/admin.php`) : session + CSRF + authentification.
  - **API publique des sites** (`routes/api.php`, `/api/v1`) : en-tête `X-Site-Key` (hash SHA-256 en base), limites de débit.
- Sites clients :
  - Kia (`kia-ci-site`) : HTML statique + relais PHP `server/relais.php` qui ajoute la clé et poste vers `/api/v1/leads` ou `/api/v1/rendez-vous`, avec file d'attente de secours (`storage/`).
  - Autres dépôts présents (`rimco-motors-next`, `rimco-motors-site`…) : non audités ici.
- Le dossier **n'est pas un dépôt git**.

## 2. Stack et versions exactes

| Élément | Version |
|---|---|
| PHP requis / PHP local | `>=8.3` / 8.5.7 (NTS, Windows) |
| Base | MySQL / MariaDB (InnoDB, utf8mb4), PDO, requêtes paramétrées |
| Migrations | Fichiers SQL `database/migrations/*.sql`, sens unique (pas de retour arrière) |
| Identifiants | UUID v7 en `CHAR(36)` ASCII |
| Auth | Session PHP (`rimco_bo`), bcrypt, CSRF, limite `login` 30 / 15 min, inactivité 1 h, durée max 12 h |
| Front admin | Tailwind CSS 4.3.5 (CLI), FlyonUI 2.4.1, police Outfit 5.3.0, TanStack table-core 9.3.1 + query-core 5.107.1, esbuild 0.28.2 |
| Docs API | OpenAPI (`docs/openapi.json`), Swagger UI 5.34.1, test de contrat |
| Qualité | PHPUnit ^12, PHPStan ^2.1 niveau 8, php-cs-fixer ^3.75 (PER) |
| Sécurité HTTP | CSP `'self'` stricte, HSTS, Referrer-Policy, Permissions-Policy, `ProductionGuard` |

État mesuré le 12/12/2026 :
- `phpstan analyse` : **0 erreur**.
- `phpunit` : 195 tests, **20 erreurs + 20 ignorés**, tous sur `Database.php:38` (connexion MySQL indisponible sur ce poste). Les tests unitaires purs passent. À revérifier avec une base de test active.

## 3. Fonctionnalités déjà présentes

| Domaine | Présent | Absent par rapport au cahier des charges |
|---|---|---|
| Sites / marques | `sites` (domaine, clé API), `marques`, `site_marques`, CRUD marques (ADMIN) | thème, coordonnées, SEO, paramètres de formulaire, règles d'attribution, config analytics |
| Utilisateurs | `users`, `user_sites`, rôles ADMIN / MANAGER / COMMERCIAL, création **en ligne de commande seulement** | écran de gestion, invitation, désactivation en UI, réinitialisation, MFA, historique |
| Droits | méthodes `canX()` sur l'enum `Role` + classes `*Access` + filtre par site dans les repositories | rôles Directrice / Marketeer, attribution individuelle des leads, masquage des données personnelles |
| Prospects | `leads` (5 types, 5 statuts, UTM, consentement), `lead_events`, liste + fiche + changement de statut, honeypot, limites de débit | assignation, règles, activités de contact, prochaine action, motif de perte, doublons, notifications, export, test drive dédié |
| Essais | type `ESSAI` + `date_souhaitee` | table dédiée, statut de confirmation, résultat |
| Catalogue | modèles (BROUILLON / PUBLIÉ / ARCHIVÉ), versions, prix FCFA, galerie, API | état « à valider », historique, statut de vérification et date du prix, disponibilité |
| Contenu | articles + pages par site, planification, date de fin, Markdown sûr, aperçu, duplication | soumission / validation, blocs, templates, landing pages, campagnes, canonical / OG, versions et retour arrière |
| Médias | WebP multi-tailles, LQIP, déduplication par hash | — (réutilisable tel quel) |
| Atelier | module Entretien complet (planning, assignation, historique) | — (hors périmètre, à conserver) |
| Tableau de bord | KPI CRM par statut et site, entonnoir, semaine | filtres (campagne, source, modèle, type), définitions des KPI, GA4, vue par rôle |
| Audit | `lead_events`, `rendez_vous_events`, logs fichiers masqués | **table d'audit transverse** (connexions, rôles, exports, publications, config) |
| Intégrations | — | configuration chiffrée et masquée, état des connecteurs |
| Sauvegardes | `db:backup` chiffré + rotation, `db:restore` vers base de contrôle | — |

## 4. Schéma de données existant

```
sites ─┬─< user_sites >── users
       ├─< site_marques >── marques ──< modeles ──< versions
       │                                   └─< modele_medias >── media
       ├─< leads ──< lead_events
       ├─< articles (modele_id → modeles)
       ├─< pages
       ├─< media
       └─< rendez_vous ──< rendez_vous_events   (lead_id → leads, modele_id → modeles)
```

Points notables : `leads.modele` est du texte libre (pas de FK vers `modeles`), la marque d'un lead n'est pas stockée, le périmètre des droits est le **site** (pas la marque).

## 5. Risques et incohérences

| # | Risque | Gravité |
|---|---|---|
| R1 | Pas de git : aucune possibilité de revenir en arrière après un changement structurant | Bloquant |
| R2 | Un COMMERCIAL voit **tous** les leads de ses sites (le cahier exige : seulement ceux attribués) | Élevée |
| R3 | MANAGER voit les coordonnées de tous les prospects (le cahier exige un masquage par défaut pour le marketing) | Élevée |
| R4 | Aucun journal d'audit pour connexions, rôles, publications, exports | Élevée |
| R5 | Comptes créés seulement en CLI ; pas de désactivation ni de réinitialisation en UI ; pas de MFA | Élevée |
| R6 | Site Kia : l'événement `form_submit_success` envoie `lead_id` (identifiant CRM) et `modele` en texte libre au dataLayer → contraire à la règle « aucun identifiant CRM dans GA4 » | Moyenne |
| R7 | Noms d'événements du site Kia différents de ceux attendus (`generate_lead`, `click_whatsapp`, `view_item`…) | Moyenne |
| R8 | Migrations sans retour arrière | Moyenne |
| R9 | Contrat de l'API leads : changer types et statuts casserait le relais Kia s'il n'est pas rétrocompatible | Moyenne |
| R10 | Aucun service d'envoi d'e-mail : invitations et notifications impossibles par e-mail | Moyenne |
| R11 | Les tests liés à la base ne tournent pas sans MySQL local ; pas de tests d'intégration HTTP ni E2E | Moyenne |
| R12 | Pas de système commercial de référence identifié : « vente confirmée » n'a pas de source externe | À clarifier |

## 6. Architecture cible minimale (on garde la stack)

On ne change ni de langage, ni de base, ni de structure de modules. Ajouts :

1. **Droits**
   - `Role` passe à 4 cas : `SUPER_ADMIN`, `DIRECTION_MARKETING`, `MARKETEER`, `COMMERCIAL`.
   - Nouvel enum `Permission` + classe `Policy` (matrice rôle → permissions, en code et testée).
   - Classe `Authorizer` appelée dans chaque service : permission + périmètre site + propriété (lead attribué). Refus = 404 pour une ressource, 403 pour une action.
   - Garder les droits en code plutôt qu'en table : plus simple, versionné, testable. Pas de privilège implicite.
2. **Audit** : table `audit_logs` (acteur, action, ressource, id, résultat, IP tronquée, user-agent court, horodatage) + service `AuditLog::record()`. Aucun secret ni donnée personnelle dans `context`.
3. **Utilisateurs** : `user_invitations` (jeton haché, expiration 72 h, usage unique), `password_resets`, `user_mfa` (TOTP RFC 6238, secret chiffré avec `APP_KEY`, implémenté sans dépendance), colonnes `actif`, `mfa_required`.
4. **Prospects** :
   - types `DEVIS`, `ESSAI`, `RAPPEL`, `CONTACT` (= information), `B2B` ; `SAV` et `LOCATION` conservés pour la compatibilité.
   - 11 statuts (correspondance donnée en §7, lot 2).
   - colonnes `assigne_id`, `marque_id`, `modele_id` (FK facultative), `ville`, `prochaine_action`, `prochaine_action_le`, `motif_perte`, `doublon_de`.
   - tables `lead_activities`, `lead_assignments`, `assignment_rules`, `test_drives`, `notifications`.
5. **Marketing** : `campaigns`, `landing_pages`, `landing_page_versions`, `block_templates`, `publication_reviews`.
6. **Intégrations** : `integration_configs` (valeur chiffrée, jamais réaffichée, affichée `••••1234`), date de dernière synchronisation.
7. **Migrations** : chaque nouvelle migration a un fichier `.down.sql` ; commande `migrate:rollback` (dernière migration seulement).

Les tables analytics ne copient aucune coordonnée : agrégats par jour × site × source × type.

## 7. Plan de travail par lots

| Lot | Contenu | Critères d'acceptation |
|---|---|---|
| **0. Prérequis** (½ j) | `git init` + commit de l'état actuel ; base de test MySQL active ; convention `.down.sql` + `migrate:rollback` ; `APP_KEY` dans `.env.example` | `composer check` vert avec base de test ; retour arrière d'une migration testé |
| **1. Fondations** | 4 rôles + `Permission` / `Policy` / `Authorizer` ; migration des comptes (ADMIN → SUPER_ADMIN, MANAGER → MARKETEER par défaut, COMMERCIAL → COMMERCIAL) ; `audit_logs` branché sur connexion, changement de rôle, publication, suppression, config ; écran Utilisateurs (invitation par lien unique, activation / désactivation, rôle et sites avec confirmation, réinitialisation) ; MFA TOTP obligatoire pour SUPER_ADMIN ; navigation et accueil par rôle | Tests unitaires de la matrice (chaque rôle × chaque permission) ; tests d'accès refusé sur chaque route d'écriture ; aucun secret dans `audit_logs` |
| **2. Prospects** | Types et statuts étendus (API rétrocompatible : anciennes valeurs acceptées et traduites) ; assignation manuelle + règles (site, marque, agence, tourniquet) ; fiche : tentative de contact, prochaine action, motif de perte ; doublons (même téléphone + site sous 30 jours = signalé, pas bloqué) ; notifications internes ; `test_drives` (jamais « confirmé » sans action d'un utilisateur) ; masquage des coordonnées pour le marketing ; export limité, confirmé et journalisé | Commercial ne voit que ses leads ; transitions testées ; double soumission testée ; export journalisé |
| **3. Marketing** | Campagnes + convention UTM ; landing pages en blocs depuis des templates ; workflow brouillon → soumis → validé → publié → archivé ; versions + retour arrière ; refus de publier une offre expirée ou non validée ; catalogue : état « à valider », historique, prix avec statut de vérification et date | Marketeer ne peut pas publier ; slug unique par site ; offre expirée refusée |
| **4. Reporting** | KPI CRM avec définition, période et source ; filtres ; connecteur GA4 Data API (agrégats seulement) ; « données non connectées » si absent ; exports autorisés ; correction du dataLayer Kia (`generate_lead`, `click_whatsapp`, `view_item`… sans `lead_id`) | Aucun KPI inventé ; test « aucune PII dans les événements » |
| **5. Qualité** | E2E par rôle (Playwright : nouvelle dépendance de dev, à valider), accessibilité, responsive, documentation, monitoring, revue sécurité et juridique (loi 2013-450) | Rapport de tests ; checklist de mise en production |

Correspondance des statuts (lot 2) : `NOUVEAU` → `NOUVEAU` (ou `ATTRIBUE` si un commercial est désigné) ; `CONTACTE` → `CONTACTE` ; `RDV_FIXE` → `ESSAI_PLANIFIE` si type ESSAI, sinon `QUALIFIE` ; `GAGNE` → `CONVERTI` ; `PERDU` → `PERDU` (motif `NON_RENSEIGNE`).

## 8. Fichiers créés ou modifiés (lots 0 et 1)

Créés :
- `database/migrations/2026_12_xx_000001_roles_et_audit.sql` (+ `.down.sql`)
- `database/migrations/2026_12_xx_000002_invitations_mfa.sql` (+ `.down.sql`)
- `src/Shared/Enums/Permission.php`
- `src/Core/Auth/Policy.php`, `src/Core/Auth/Authorizer.php`
- `src/Core/Crypto.php` (chiffrement AES-256-GCM avec `APP_KEY`)
- `src/Modules/Audit/` : `AuditLog.php`, `AuditRepository.php`, `AuditController.php`, `views/index.php`
- `src/Modules/Users/` : `UserController.php`, `UserAdminService.php`, `InvitationService.php`, `Totp.php`, `views/index.php`, `views/form.php`, `views/invitation.php`, `views/mfa.php`
- `tests/Unit/Auth/PolicyTest.php`, `tests/Unit/Auth/AuthorizerTest.php`, `tests/Unit/Users/TotpTest.php`, `tests/Unit/Audit/AuditLogTest.php`, `tests/Integration/AccessDeniedTest.php`

Modifiés :
- `src/Shared/Enums/Role.php`, `src/Modules/Users/User.php`, `AuthService.php`, `AuthController.php`
- `src/Modules/*/*Access.php` (Catalogue, Contenu, Entretien) et `LeadService.php` : appel à `Authorizer`
- `src/Core/Migrator.php`, `bin/console.php` (`migrate:rollback`, migration des rôles)
- `routes/admin.php`, `views/layouts/admin.php` (navigation par rôle), `src/Modules/Dashboard/*` (accueil par rôle)
- `config/app.php`, `.env.example` (`APP_KEY`), `docs/architecture.md`, `docs/openapi.json`, `README.md`

## 9. Questions bloquantes

1. **Git** : j'initialise un dépôt git dans `D:/projet/rimco-backoffice` et je commite l'état actuel avant tout changement ? (Défaut proposé : oui.)
2. **Comptes MANAGER existants** : ils deviennent MARKETEER (moindre privilège) ou DIRECTION_MARKETING ? (Défaut proposé : MARKETEER ; le Super Admin promeut ensuite.)
3. **Envoi d'e-mails** : un fournisseur existe-t-il (SMTP, Resend…) ? (Défaut proposé : invitation par lien à usage unique affiché une fois au Super Admin ; e-mail ajouté quand le fournisseur est connu.)
4. **Vente confirmée** : existe-t-il un CRM ou un DMS de référence ? (Défaut proposé : le back-office reste la référence ; « CONVERTI » est saisi par le commercial et marqué « source : back-office ».)
