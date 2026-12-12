# RIMCO — Back-office partagé

Un seul back-office pour **tous les sites** RIMCO MOTORS (rimco-motors.com, kia-ci.com, greatwall-ci.com…).
Chaque site garde son propre code et son propre design ; il lit ses contenus et envoie ses formulaires
à ce back-office via une **API JSON**.

- Stack : **PHP 8.3+**, **MySQL / MariaDB**, **JavaScript natif** — sans framework.
- Composer ne sert qu'au chargement automatique des classes et aux outils de qualité.
- Tableaux : **TanStack Table v9** + **TanStack Query v5** (versions « core », sans React), empaquetés
  dans `public/assets/js/vendor/tanstack.js` (fichier versionné : Node n'est pas nécessaire en production).
- Styles : **Tailwind CSS v4** (CLI) + **FlyonUI 2.4.1** (plugin Tailwind, uniquement les boutons `.btn` et l'indicateur `.loading`, CSS pur sans JavaScript), source dans `resources/css/app.css`, fichier généré `public/assets/css/admin.css`
- Police : **Outfit** (variable, `@fontsource-variable/outfit` 5.3.0), auto-hébergée dans `public/assets/fonts/` (aucun CDN)
- Accueil : **Tableau de bord** (`/`) : cartes « bento » rendues côté serveur (graphiques SVG sans JavaScript)
- **Catalogue véhicules** (`/catalogue`) : marques, modèles, galeries photos, versions et prix en FCFA, servis aux sites par l'API
- **Contenu** (`/contenu`) : articles (actualités, promotions, événements, conseils) et pages fixes de chaque site, brouillon → publié
  (ou planifié) → archivé, texte en Markdown restreint converti en HTML sûr, servis aux sites par l'API
- **Entretien** (`/entretien`) : rendez-vous d'atelier (révision, vidange, diagnostic, carrosserie, garantie, rappel…), planning
  de la semaine, suivi DEMANDE → CONFIRMÉ → EN ATELIER → TERMINÉ → RESTITUÉ avec historique, compte rendu et montant facturé ;
  reçus des sites par l'API ou créés depuis une demande SAV
- Architecture détaillée : [docs/architecture.md](docs/architecture.md)

## Installation (développement local)

Prérequis : PHP ≥ 8.3 avec les extensions `pdo_mysql`, `mbstring`, `fileinfo`, `curl` et **`gd`**
(décommenter `extension=gd` dans `php.ini`), MySQL ou MariaDB, Composer.

```bash
composer install
cp .env.example .env            # puis adapter DB_*, APP_URL, MEDIA_URL
php bin/console.php migrate
php bin/console.php site:create kia "Kia Côte d'Ivoire" kia-ci.com
php bin/console.php user:create moi@rimco.ci "Mon Nom" ADMIN
php -S 127.0.0.1:8080 -t public public/index.php
```

`site:create` affiche la **clé API du site une seule fois** : la copier dans le `.env` du site concerné.
En cas de perte ou de fuite : `php bin/console.php site:rotate-key kia`.

## Commandes

| Commande | Rôle |
|---|---|
| `php bin/console.php migrate` | Applique les nouvelles migrations SQL |
| `php bin/console.php site:create <code> <nom> <domaine>` | Déclare un site et génère sa clé API |
| `php bin/console.php site:rotate-key <code>` | Remplace la clé d'un site |
| `php bin/console.php user:create <email> <nom> <ADMIN\|MANAGER\|COMMERCIAL> [sites]` | Crée un compte (mot de passe demandé, 8 caractères min.) |
| `php bin/console.php user:password <email>` | Change le mot de passe d'un compte (stocké en bcrypt) |
| `php bin/console.php demo:seed` | **Local uniquement** (`APP_ENV=local`, refusé sinon) : crée ~60 demandes de démonstration réparties sur 21 jours et sur les sites existants (`utm_source = demo`) pour juger le tableau de bord |
| `php bin/console.php demo:purge` | Supprime uniquement les demandes de démonstration (`utm_source = demo`) |
| `php bin/console.php catalogue:seed` | **Local uniquement** (`APP_ENV=local`) : crée le catalogue de démonstration — Kia (Picanto, Sportage, Sorento, K2700) liée au site `kia`, Haval (Jolion, H6, H9) et Great Wall (Poer, Wingle 7, Wingle 5) liées au site `greatwall`, 2 à 3 versions chiffrées par modèle, tous publiés. Un site dont le code commence par `rimco` reçoit toutes les marques. **Idempotent** : ce qui existe déjà (même slug) est conservé tel quel |
| `php bin/console.php contenu:seed` | **Local uniquement** (`APP_ENV=local`) : pour chaque site (sauf ceux dont le code finit par `-test`), 4 pages publiées (À propos, Services, Location, Contact) et 5 articles : lancement d'un modèle, promotion de fin d'année liée à un modèle du catalogue (si `catalogue:seed` a été lancé), portes ouvertes à Abidjan (avec date de fin), conseil d'entretien, et une actualité **planifiée** à J+10. **Idempotent** (même slug sur le même site = conservé tel quel). Coordonnées fictives |
| `php bin/console.php entretien:seed` | **Local uniquement** (`APP_ENV=local`) : 25 rendez-vous d'atelier de démonstration sur les sites `kia` et `greatwall`, répartis de J-9 à J+10 (semaine dernière, en cours, suivante), statuts cohérents avec la date (passé : restitué, terminé, absent, annulé ; aujourd'hui : en atelier ; à venir : confirmé ou demande), historique, compte rendu et montant pour les interventions terminées. **Idempotent** (même immatriculation sur le même site = conservé tel quel) |
| `composer test` | Tests unitaires (PHPUnit) |
| `composer analyse` | Analyse statique (PHPStan niveau 8) |
| `composer lint` / `composer fix` | Style de code (PER Coding Style) |
| `composer check` | Les trois à la suite : à lancer avant chaque commit |
| `npm run build:css` | Regénère `public/assets/css/admin.css` (Tailwind) : à lancer après toute modification de `resources/css/app.css` ou après l'ajout d'une classe dans une vue ou un fichier JS |
| `npm run watch:css` | Idem en continu pendant le développement |
| `npm run build:fonts` | Copie la police Outfit (`.woff2` latin + licence) de `node_modules` vers `public/assets/fonts/` |
| `npm install && npm run build` | Regénère TanStack, Swagger UI, la police et le CSS dans `public/assets` (seulement après une mise à jour des versions dans `package.json`) |

## API (pour les sites)

**Documentation interactive (Swagger UI) : `/api-docs`** — réservée aux administrateurs, avec « Try it out ».
La spécification brute est sur `/api-docs/openapi.json` (importable dans Postman, Insomnia, ou un générateur de client).
Source : [docs/openapi.json](docs/openapi.json). Un test (`OpenApiContractTest`) échoue si une route,
une valeur d'énumération ou une colonne triable change dans le code sans mise à jour de ce fichier.

Toutes les routes `/api/v1` exigent le header `X-Site-Key: <clé du site>`.

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/v1/site` | Informations du site appelant (vérifie la clé) |
| POST | `/api/v1/leads` | Enregistre une demande (devis, essai, SAV, location, contact) — 20 / minute |
| POST | `/api/v1/rendez-vous` | Formulaire « Prendre rendez-vous » de l'atelier (type, client, véhicule, date souhaitée obligatoire, consentement) — 5 / 10 min par visiteur, 300 / h par site ; réponse 201 `{ id, recu: true }` |
| GET | `/api/v1/entretien/types` | Types d'intervention à proposer : `value`, `label`, `dureeMinutes` |
| GET | `/api/v1/medias/{id}` | Une image prête à afficher : `src`, `srcset`, `width`, `height`, `lqip` |
| GET | `/api/v1/marques` | Marques actives affichées par le site (logo au format image ci-dessus, nombre de modèles publiés) |
| GET | `/api/v1/marques/{marque}/modeles` | Modèles publiés d'une marque, avec `prixAPartirDe` (FCFA, `null` = sur demande) ; filtre `?categorie=SUV` |
| GET | `/api/v1/marques/{marque}/modeles/{modele}` | Fiche complète : description, image, galerie, versions actives (prix, énergie, boîte, équipements) |
| GET | `/api/v1/articles?type=&page=&limit=` | Articles **en ligne** du site, les plus récents d'abord (12 par page, 50 max) ; `type` = `ACTUALITE`, `PROMOTION`, `EVENEMENT`, `CONSEIL` |
| GET | `/api/v1/articles/{slug}` | Un article : `corps` (texte source) et `corpsHtml` (HTML sûr, insérable tel quel), image, dates, modèle lié |
| GET | `/api/v1/pages` | Pages publiées du site (liste légère : slug, titre, ordre) |
| GET | `/api/v1/pages/{slug}` | Une page : `corps`, `corpsHtml`, `seoTitre`, `metaDescription`, image |

Catalogue : un site ne voit que les marques **actives** qui lui sont liées, leurs modèles **publiés** et leurs versions **actives** ;
tout le reste répond 404. `{marque}` et `{modele}` sont les slugs (ex. `/api/v1/marques/kia/modeles/sportage`).

Contenu : un site ne voit que **son** contenu ; un article est « en ligne » s'il est publié, que sa date de publication est atteinte
et que sa date de fin (promotion, événement) ne l'est pas. Brouillon, archivé, planifié, expiré ou contenu d'un autre site : 404.

Réponses : `{ "data": …, "meta": {…}, "timestamp": "…" }` ;
erreurs : `{ "statusCode": 422, "message": "…", "error": { "code": "VALIDATION_FAILED", "details": { "fields": {…} } } }`.

## Rôles, droits et sécurité des comptes

| Rôle | Ce qu'il fait | Coordonnées des prospects |
|---|---|---|
| Super Admin | Plateforme, marques, utilisateurs, journal d'audit, API. Tous les sites. Double authentification obligatoire. | Oui |
| Direction Marketing | Contenus, catalogue, médias de ses sites ; chiffres agrégés. | Non |
| Marketeur | Contenus, catalogue, médias de ses sites ; chiffres agrégés. | Non |
| Commercial | Demandes et rendez-vous d'atelier de ses sites. | Oui |

- La matrice des droits est dans `src/Shared/Auth/Policy.php` (une seule source), testée case par case (`tests/Unit/Auth/PolicyTest.php`).
- Chaque page sensible déclare sa permission (`CanMiddleware`, `routes/admin.php`) et les services la revérifient : masquer un lien ne protège rien.
- Comptes créés par invitation (`/utilisateurs/inviter`) : lien à usage unique (72 h) affiché une fois au Super Admin, à transmettre par un canal sûr. Mot de passe oublié : lien de réinitialisation (2 h) créé par un Super Admin.
- Double authentification TOTP (RFC 6238), secret chiffré avec `APP_KEY`, 8 codes de secours hachés.
- Journal d'audit en ajout seul (`/audit`) : connexions, rôles, accès refusés, publications, suppressions, configuration. Jamais de mot de passe, jeton, secret, e-mail ni téléphone.

## Prospects (lot 2)

- **11 statuts** : Nouveau → Attribué → (À rappeler) → Contacté → Qualifié → Essai planifié → Essai réalisé → Devis envoyé → Négociation → Converti, ou Perdu (motif obligatoire, réouverture possible). Transitions dans `src/Shared/Enums/StatutLead.php`. Le tableau de bord les regroupe en 5 étapes (`PhaseLead`).
- **Commercial** : ne voit que les demandes qui lui sont attribuées (liste, fiche, tableau de bord) ; une autre demande répond 404.
- **Attribution** : à la main sur la fiche (Super Admin) ou automatique par règles (`/leads/regles` : site, type, agence ; un commercial désigné ou chacun son tour). Le commercial reçoit une notification interne (cloche), sans coordonnée du client dans le titre.
- **Suivi** : « Noter un contact » (canal, résultat, note, prochaine action et échéance). Une demande pas encore jointe passe d'elle-même à « Contacté » ou « À rappeler ». Filtre « Relance en retard ».
- **Doublons** : même numéro sur le même site sous 30 jours = demande créée et signalée. Formulaire identique renvoyé sous 10 minutes = aucune nouvelle demande (même identifiant renvoyé).
- **Essais routiers** : une demande d'essai crée un essai « à confirmer » ; seul un utilisateur le confirme (date obligatoire), puis réalisé, absent ou annulé.
- **Export CSV** (Super Admin) : filtres en cours, 5 000 lignes au plus, case de confirmation, ligne dans le journal d'audit (sans la recherche libre), formules neutralisées.

## Déploiement

- La racine web du serveur doit être **`public/`** (jamais la racine du projet ; si c'est le cas par erreur, le `.htaccess`
  de la racine refuse tout).
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`. **L'application refuse de démarrer** en production si
  `APP_DEBUG=true`, si `APP_URL` n'est pas en `https://`, si `DB_USERNAME=root` ou si `DB_PASSWORD` fait moins de 16 caractères.

### HTTPS obligatoire

- Certificat : Let's Encrypt (Certbot) ou celui de l'hébergeur.
- Apache : `public/.htaccess` redirige déjà HTTP → HTTPS (301). Nginx : `return 301 https://$host$request_uri;` sur le port 80.
- L'application le vérifie aussi (`FORCE_HTTPS`, actif par défaut hors `APP_ENV=local`) : lecture redirigée, écriture en clair refusée.
  Derrière un proxy/CDN qui termine le HTTPS, transmettre `HTTPS=on` à PHP (Apache : `SetEnvIf X-Forwarded-Proto https HTTPS=on`),
  sinon la redirection boucle.
- L'en-tête HSTS (`Strict-Transport-Security`) est ajouté automatiquement dès que la requête arrive en HTTPS.
- Dans `php.ini` : `expose_php = Off`, `display_errors = Off`, `session.cookie_secure = 1`.

### Base de données fermée

- MySQL n'écoute que sur la machine ou le réseau privé : `bind-address = 127.0.0.1` dans `my.cnf`, port 3306 fermé au pare-feu.
- Un utilisateur dédié, avec seulement les droits nécessaires (jamais `root`) :

```sql
CREATE USER 'rimco_app'@'localhost' IDENTIFIED BY '<mot de passe long et aléatoire>';
GRANT SELECT, INSERT, UPDATE, DELETE ON rimco_backoffice.* TO 'rimco_app'@'localhost';
-- Migrations : utilisateur séparé (CREATE, ALTER, INDEX, DROP, REFERENCES), utilisé seulement pour php bin/console.php migrate.
-- Sauvegardes : utilisateur séparé en lecture seule (SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT).
```

### Sauvegardes automatiques

`php bin/console.php db:backup` : dump cohérent (sans bloquer le site), compressé, **chiffré** (AES-256-GCM avec `BACKUP_PASSPHRASE`,
obligatoire en production), rangé dans `storage/backups` (ou `BACKUP_DIR`), puis rotation : 7 jours + 4 semaines + 6 mois.

```bash
# crontab -e (utilisateur du site) : chaque nuit à 2 h 30
30 2 * * * cd /var/www/rimco-backoffice && php bin/console.php db:backup >> storage/logs/backup.log 2>&1
```

1. **Copier les sauvegardes hors du serveur** (sinon une panne du disque emporte la base ET ses copies) : stockage objet
   (S3, Backblaze B2, Scaleway…) avec un compte qui peut écrire mais pas supprimer, par ex. `rclone copy storage/backups remote:rimco-backups`
   dans le même cron.
2. **Garder `BACKUP_PASSPHRASE` ailleurs que sur le serveur** (gestionnaire de mots de passe) : sans elle, aucune restauration possible.
3. **Tester une restauration chaque mois**, dans une base de contrôle :
   `php bin/console.php db:restore storage/backups/<fichier>.sql.gz.enc rimco_backoffice_restauration`
   (la base principale est refusée, sauf `--ecraser-base-principale` en cas de vraie reprise après incident).

### Tests sur une base séparée

Les tests n'utilisent jamais la base principale : `DB_TEST_DATABASE` (défaut `<DB_DATABASE>_test`), créée par
`php bin/console.php db:test-setup`. Ils refusent de tourner si `APP_ENV=production`.

### Surveillance

- Journaux dans `storage/logs` (30 jours, e-mails et téléphones masqués). Une erreur 500 affiche une **référence** qui permet de
  retrouver le détail dans le journal.
- Alerte « Connexion bloquée : trop d'échecs sur un même compte » : signe d'une attaque sur un compte.
- Brancher une alerte sur les erreurs 5xx et l'espace disque (monitoring de l'hébergeur ou UptimeRobot sur `/login`).
- Apache : `public/.htaccess` est fourni. Nginx : rediriger vers `index.php` et servir `public/media`
  directement avec `Cache-Control: public, max-age=31536000, immutable`.
- Idéalement, servir `public/media` depuis un domaine média derrière un CDN (`MEDIA_URL`).
- Activer **OPcache** en production.
