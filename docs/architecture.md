# Architecture

## Vue d'ensemble

```
 rimco-motors.com    kia-ci.com    greatwall-ci.com    …          ← chaque site : son code, son design
        │                │                │
        └──── API JSON (/api/v1, header X-Site-Key) ────┘
                         │
              ┌──────────▼───────────┐
              │  BACK-OFFICE (ce dépôt) │  ← un seul outil pour toutes les équipes
              │  écrans + API           │
              └──────────┬───────────┘
                 MySQL (site_id partout)   +   public/media (WebP, CDN)
```

Un site ne se connecte **jamais** à la base : il passe par l'API, avec **sa** clé.
La base ne stocke que l'empreinte SHA-256 des clés.

## Arborescence

```
public/              seul dossier exposé au web (index.php, assets/, media/)
config/              app.php, database.php, middleware.php, services.php
routes/              api.php (sites) · admin.php (écrans)
bin/console.php      commandes d'administration
database/migrations  fichiers SQL, appliqués dans l'ordre, jamais modifiés après coup
src/
  Core/              outils GÉNÉRIQUES uniquement — aucune notion métier
  Middleware/        ApiKey, Session, Csrf, Auth, RateLimit, SecurityHeaders
  Modules/<Domaine>/ un dossier par domaine, toujours la même structure
  Shared/            Enums, Uuid, Pagination, helpers d'affichage
views/               layouts/, partials/ (loader, pagination, icon), errors/ (communs à tous les modules)
storage/             cache/, logs/ (hors du web)
tests/Unit/          tests PHPUnit
```

## Le contrat d'un module

Chaque module (`Leads`, `Media`, `Catalogue`, `Contenu`, `Entretien`, `Sites`, `Users`…) contient les mêmes fichiers :

| Fichier | Rôle | Règle |
|---|---|---|
| `XController.php` | Écrans du back-office | Court : reçoit, appelle le Service, répond |
| `XApiController.php` | Routes de l'API | Idem, réponse `Response::json()` |
| `XService.php` | Règles métier | Droits d'accès, transitions, transactions |
| `XRepository.php` | Accès à la base | **Le seul endroit où il y a du SQL** |
| `XSchema.php` | Règles de validation | Jamais de validation ailleurs |
| `X.php` | Entité (readonly) | `fromRow()` pour la construire depuis la base |
| `views/*.php` | Gabarits | Affichage seulement, toute valeur passe par `e()` |

Le JavaScript d'un écran est dans `public/assets/js/modules/<module>.js` (seul `public/` est servi) ;
les utilitaires JS communs sont dans `public/assets/js/core/`.

**Ajouter un module** : copier la structure de `Leads`, ajouter une migration, déclarer les routes.
Les classes sont construites automatiquement (`Application::get()`), sauf celles qui ont besoin
de configuration : leur fabrique va dans `config/services.php`.

## Tableaux de données (TanStack Table + Query)

```
public/assets/js/
  vendor/tanstack.js     Table v9 + Query v5, empaquetés par esbuild (npm run build:vendor) — ne pas modifier à la main
  core/api.js            getJson() / upload() : lisent l'enveloppe { data, meta } et les erreurs
  core/query-client.js   QueryClient partagé (cache 30 s, une seule nouvelle tentative sur erreur réseau)
  core/data-table.js     createServerTable() : tableau générique, réutilisable par tous les modules
  modules/leads-table.js colonnes et filtres du tableau des demandes (rafraîchi toutes les 30 s)
  modules/media-table.js tableau de la médiathèque (vignettes avec aperçu flou)
  modules/media-upload.js envoi d'image ; émet « medias:changed » → le tableau appelle invalidate()
```

Les modules communiquent par événements DOM (ex. `medias:changed`) plutôt qu'en s'important
les uns les autres : un script de page n'est ainsi jamais chargé deux fois.

Cache navigateur : les scripts de page sont versionnés (`asset()` ajoute `?v=`), mais les modules
qu'ils importent ne le sont pas. Le `.htaccess` sert donc les `.js` en `Cache-Control: no-cache`
(revalidation, réponse 304 si inchangé) : une mise à jour est prise en compte immédiatement.

Fonctionnement :

1. Le serveur rend un tableau HTML classique (utilisable sans JavaScript) **et** la même page de données
   en JSON dans `<script type="application/json">` : le tableau JS démarre sans requête.
2. Tri, filtres et pagination sont **faits par le serveur** (`manualSorting`, `manualPagination`) :
   la même route répond en JSON quand le header `Accept: application/json` est présent.
3. TanStack Query met chaque page en cache, garde les lignes affichées pendant le chargement
   (`keepPreviousData`) et rafraîchit la liste toutes les 30 s (nouvelles demandes sans recharger).
4. L'état (tri, page, filtres) est écrit dans l'URL : un lien partagé ou un rechargement retrouve le même tableau.
5. Les colonnes triables sont une **liste blanche** (`LeadRepository::ORDER_COLUMNS`) : aucune valeur
   envoyée par le navigateur n'arrive telle quelle dans `ORDER BY`.

Ajouter un tableau à un module : une route qui répond en JSON avec `Pagination::meta()`,
une liste blanche de tri, puis un fichier `modules/<module>-table.js` qui appelle `createServerTable()`.

## Tableau de bord (`/`)

Module `src/Modules/Dashboard/` : `DashboardController` (HTML seulement, pas d'endpoint JSON : rien à ajouter à `docs/openapi.json`),
`DashboardService` (assemble les données d'un utilisateur), `DashboardRepository` (**tout le SQL**, cinq requêtes `GROUP BY` / `LIMIT`,
jamais de boucle de requêtes), `DashboardMetrics` (classe **pure**, sans base ni horloge : parts en %, taux de conversion, longueur d'arc,
semaines, heure relative ; testée dans `tests/Unit/Dashboard/`), `DashboardData` (objet immuable envoyé au gabarit).
`DemoDataService` / `DemoDataRepository` alimentent les commandes `demo:seed` et `demo:purge` (voir README).

- **Isolation par site** : chaque requête reçoit `User::visibleSiteIds()` (`null` = tous, liste vide = rien). Un commercial Kia ne voit jamais
  Great Wall : accueil, « À traiter », calendrier, accordéon et compteur d'images sont filtrés. Test d'intégration :
  `DashboardSiteIsolationTest` (données créées puis annulées dans une transaction ; ignoré si la base est injoignable).
- **Taux de conversion** = demandes `GAGNE` ÷ total des demandes visibles (une décimale, 0 sans demande). Les parts en pourcentage sont des entiers
  dont la somme fait toujours 100 (méthode du plus fort reste).
- **Calendrier** : demandes dont `date_souhaitee` tombe dans la semaine du lundi au dimanche ; `?semaine=AAAA-MM-JJ` est validé
  (`DashboardMetrics::weekStart`) : valeur absente, mal formée, impossible, ou à plus de 800 jours → semaine courante ; une date valide
  qui n'est pas un lundi est ramenée au lundi de sa semaine.
- **Lien actif du menu** : `/` n'est actif que sur le chemin exact (`str_starts_with('/', …)` serait vrai partout).

## Catalogue véhicules (`/catalogue`)

Module `src/Modules/Catalogue/` (migration `2026_11_16_000001_create_catalogue_tables.sql`).

| Fichier | Rôle |
|---|---|
| `Marque`, `Modele`, `Version` | Entités readonly (`fromRow()`) ; `Modele::toListArray()` = ligne du tableau TanStack |
| `MarqueRepository`, `ModeleRepository`, `VersionRepository` | Tout le SQL ; `ModeleRepository::ORDER_COLUMNS` = liste blanche du tri |
| `CatalogueSchema` | Validation (marque, modèle, version, statut, galerie, filtres, filtre de l'API) |
| `CatalogueAccess` | **Droits**, classe pure testée : qui voit, qui modifie, quelles images sont autorisées |
| `CatalogueService` | Règles du back-office : slugs uniques, images autorisées, transitions, galerie, versions |
| `CatalogueApiService` | Lectures de l'API des sites (périmètre du site, nombre de requêtes constant) |
| `Prix`, `Galerie` | Calculs purs : prix « à partir de », saisie « 12 500 000 », ordre de la galerie |
| `CatalogueController`, `CatalogueApiController` | Écrans et API |
| `CatalogueDemoService` | Commande `catalogue:seed` (local uniquement, idempotente) |

**Modèle de données**

```
marques (slug unique, logo_media_id → media SET NULL, ordre, actif)
   ├── site_marques (site_id, marque_id)        quels sites affichent la marque
   └── modeles (marque_id RESTRICT, slug unique PAR marque, categorie, statut, image_media_id → media SET NULL)
          ├── modele_medias (modele_id CASCADE, media_id CASCADE, ordre)   galerie
          └── versions (modele_id CASCADE, prix BIGINT FCFA NULL = sur demande, carburant, boite, actif)
```

- **Prix « à partir de »** : jamais stocké. `MIN(prix)` des versions actives (sous-requête `ModeleRepository::PRIX`,
  servie par l'index `(modele_id, actif, prix)`) ; même règle en PHP dans `Prix::aPartirDe()` (testée). `MIN` ignore les prix `NULL`.
- **Énumérations** (`Shared/Enums`) : `CategorieVehicule`, `StatutPublication` (transitions dans `nextAllowed()` :
  brouillon → publié/archivé, publié → brouillon/archivé, archivé → brouillon), `Carburant`, `Boite`. Toutes vérifiées par `OpenApiContractTest`.
- **Slugs** (`Shared/Slug`) : déduits du nom si le champ est vide (translittération par table : iconv écrit « C^ote » sous Windows).

**Droits** (`CatalogueAccess`, mêmes réponses que les demandes : hors périmètre = 404)

| Rôle | Marques | Modèles, versions, galerie | Lecture |
|---|---|---|---|
| ADMIN | créer, modifier, lier aux sites, supprimer (si vide) | tout | tout, y compris une marque liée à aucun site |
| MANAGER | — (403) | marques affichées par **ses** sites | marques de ses sites |
| COMMERCIAL | — (403) | — (403) | marques de ses sites (prix, fiches, équipements) |

**Règles métier**

- Un modèle naît en **brouillon** ; seule une fiche `PUBLIE` d'une marque **active** est servie aux sites.
- Suppression physique d'un **brouillon** seulement ; un modèle publié s'**archive**. Une marque qui a des modèles ne se supprime
  pas (message + clé étrangère `RESTRICT`) : on la **désactive**.
- **Images** : choisies dans la médiathèque (aucun envoi ici). Autorisées : images partagées + images des sites qui affichent la marque
  (limités aux sites de l'utilisateur s'il n'est pas administrateur). L'API sert donc ces images au site sans revérifier leur site d'origine.
- La marque d'un modèle ne change pas après création (elle fait partie de son adresse `/kia/sportage`).
- Toute modification d'une version ou de la galerie met à jour `modeles.updated_at`.

**Écrans** : `/catalogue` (cartes des marques + tableau serveur TanStack `catalogue-table.js`, même route en JSON avec
`Accept: application/json`), `/catalogue/marques/nouvelle` et `/catalogue/marques/{id}` (administrateur : identité, sites, logo),
`/catalogue/modeles/nouveau`, `/catalogue/modeles/{id}` (fiche : informations + image principale, publication, galerie avec
avancer / reculer / retirer, versions), `/catalogue/versions/{id}` (modification ; lecture seule pour un commercial).
Formulaires refusés : valeurs et erreurs gardées en session (`catalogue_form`), réaffichées sous chaque champ (`aria-invalid`,
`aria-describedby`) après la redirection. `catalogue.js` demande confirmation avant une suppression (`data-confirm`).

**API** : `GET /api/v1/marques`, `/marques/{marque}/modeles`, `/marques/{marque}/modeles/{modele}` (voir README et `docs/openapi.json`).
Nombre de requêtes constant : 2 pour les marques, 3 pour une liste de modèles, 5 pour une fiche — toutes les images
(logo, image principale, galerie) sont chargées en un seul `WHERE id IN (…)` (`MediaRepository::findMany()`).

**Tests** : `tests/Unit/Catalogue/` (schémas, énumérations et transitions, prix, slugs, galerie, droits) et
`CatalogueApiSiteIsolationTest` (intégration, transaction annulée) : un site ne voit ni les marques d'un autre site,
ni une marque désactivée, ni un brouillon ou un modèle archivé, ni une version masquée (qui ne compte pas non plus dans le prix).

## Contenu : articles et pages (`/contenu`)

Module `src/Modules/Contenu/` (migration `2026_11_16_000002_create_contenu_tables.sql`).

| Fichier | Rôle |
|---|---|
| `Article`, `Page` | Entités readonly (`fromRow()`, `toListArray()` = ligne du tableau TanStack) |
| `ArticleRepository`, `PageRepository` | Tout le SQL (y compris la lecture des modèles du catalogue liés) ; `ORDER_COLUMNS` = listes blanches du tri |
| `ContenuSchema` | Validation (article, page, statut, duplication, aperçu, filtres, filtre de l'API) |
| `ContenuAccess` | **Droits**, classe pure testée |
| `ContenuService` | Règles du back-office : slugs uniques par site, dates, images et modèle autorisés, transitions, duplication |
| `ContenuApiService` | Lectures de l'API des sites (nombre de requêtes constant) |
| `Markdown` | Conversion **Markdown restreint → HTML sûr**, classe pure testée (dont tentatives XSS) |
| `ContenuController`, `ContenuApiController` | Écrans et API |
| `ContenuDemoService` | Commande `contenu:seed` (local uniquement, idempotente) |

**Modèle de données**

```
articles (site_id → sites RESTRICT, slug unique PAR site, type, titre, chapo, corps MEDIUMTEXT, statut,
          publie_le, fin_le, image_media_id → media SET NULL, modele_id → modeles SET NULL, auteur_id → users SET NULL)
pages    (site_id → sites RESTRICT, slug unique PAR site, titre, corps, seo_titre, meta_description, statut, ordre,
          image_media_id → media SET NULL, auteur_id → users SET NULL)
```

- **Un site par article** (pas de diffusion multi-sites) : l'adresse (`/actualites/<slug>`), l'unicité du slug et les droits d'un
  responsable dépendent du site. Pour reprendre un article ailleurs : **Dupliquer** (copie en brouillon sur le site choisi, slug rendu
  unique, image et modèle repris seulement s'ils restent autorisés sur ce site). Le site d'un contenu ne change pas après création.
- **Énumérations** (`Shared/Enums`) : `TypeArticle` (ACTUALITE, PROMOTION, EVENEMENT, CONSEIL), `StatutPublication` (réutilisé : mêmes
  transitions que le catalogue) et `EtatArticle`, **calculé, jamais stocké** : `BROUILLON`, `PLANIFIE` (publié, date future), `EN_LIGNE`,
  `EXPIRE` (date de fin atteinte), `ARCHIVE`. `EtatArticle::of()` et le filtre SQL `ArticleRepository::VISIBLE` appliquent la même règle.
- **Heure** : « maintenant » vient de PHP (`Africa/Abidjan` = UTC+0) et est passé en paramètre aux requêtes (jamais `NOW()` de MySQL, dont le
  fuseau peut différer). Les `<input type="datetime-local">` sont lus par la règle `datetime` du `Validator` (normalisée en `AAAA-MM-JJ HH:MM:SS`).
  L'API renvoie les dates en ISO 8601 (`2026-11-10T08:00:00+00:00`).

**Corps du texte : Markdown restreint** (pas d'éditeur riche externe : la CSP interdit les CDN ; jamais de HTML stocké puis recopié)

- Syntaxe : `##`/`###` titres (`#` donne aussi un `h2` : le `h1` est le titre de la page), `**gras**`, `*italique*`, listes `-` et `1.`,
  liens `[texte](adresse)`, ligne vide = paragraphe, retour à la ligne = `<br>`.
- **Échappement systématique** : les liens sont mis de côté, **tout** le reste passe par `htmlspecialchars`, puis gras et italique sont
  appliqués au texte déjà échappé. Les seules balises produites sont `h2 h3 p br ul ol li strong em a`.
- **Liens** : liste blanche de formes (`http(s)://hôte…`, `mailto:`, `tel:`, chemin du site `/…`) ; tout le reste (`javascript:`, `data:`,
  `//autre-site`, antislash…) reste du texte sans lien. Écart assumé avec « http/https uniquement » : `mailto:`/`tel:` servent la page Contact.
- L'API renvoie `corps` (source) **et** `corpsHtml` (généré à la lecture, jamais stocké) ; les sites l'insèrent tel quel.
- **Aperçu** dans le back-office : `POST /contenu/apercu` (JSON, jeton CSRF) appelle le même convertisseur ; `contenu.js` l'affiche à
  l'ouverture du volet « Aperçu du rendu » (sans JavaScript : rendu de la dernière version enregistrée).

**Droits** (`ContenuAccess` + `Role::canEditContenu()` ; hors périmètre = 404)

| Rôle | Articles et pages |
|---|---|
| ADMIN | tout, sur tous les sites |
| MANAGER | créer, modifier, publier / planifier, archiver, dupliquer, supprimer un brouillon — sur **ses** sites |
| COMMERCIAL | lecture seule (formulaire désactivé, aperçu ouvert) sur ses sites ; toute écriture → 403 |

**Règles métier** : un contenu naît en brouillon (ou « Créer et publier ») ; publier sans date = maintenant, avec une date future = planifié ;
seul un **brouillon** se supprime, un contenu publié s'**archive** ; la date de fin doit suivre la date de publication ; image = image
partagée ou du site du contenu ; modèle lié = modèle d'une marque affichée par le site (l'API ne l'expose que s'il est publié et sa marque active).

**Écrans** : `/contenu` (articles) et `/contenu/pages` (onglets), tableaux serveur TanStack (`contenu-table.js`, même route en JSON avec
`Accept: application/json`, filtres site / type / statut / recherche) ; `/contenu/articles/nouveau`, `/contenu/articles/{id}`,
`/contenu/pages/nouvelle`, `/contenu/pages/{id}`. Formulaires **sur toute la largeur et sans défilement en 1366 × 768** (mesuré : bas du
`<form>` entre 742 et 766 px) : à gauche (2/3) champs courts côte à côte puis le texte qui remplit la hauteur
(`field grid-rows-[auto_1fr_auto]`), à droite (1/3) site, dates, modèle lié / référencement, aide et aperçu repliés, en bas une rangée
d'images défilante (`_image-picker` en mode `compact`, copie de celui du catalogue) et les boutons alignés à droite ; une colonne sur mobile.
Statut (publier / planifier, archiver, brouillon) dans l'en-tête ; dupliquer et supprimer sous le formulaire.

**API** : `GET /api/v1/articles`, `/articles/{slug}`, `/pages`, `/pages/{slug}` (voir README et `docs/openapi.json`). Liste d'articles en
4 requêtes (total, page, images en un lot `MediaRepository::findMany()`, modèles liés en un lot), fiche en 3, pages en 1 ou 2.

**Tests** : `tests/Unit/Contenu/` — `MarkdownTest` (syntaxe, échappement, `<script>`, attributs, `javascript:` sous plusieurs formes, UTF-8
invalide), `ContenuSchemaTest`, `ContenuAccessTest`, `EtatArticleTest` (planifié, expiré, à la seconde près) et
`ContenuApiSiteIsolationTest` (intégration, transaction annulée, heure fixée) : un site ne voit ni le contenu d'un autre, ni brouillon,
archivé, planifié ou expiré ; modèle lié absent s'il n'est pas publié ou pas affiché par le site.

## Entretien : rendez-vous d'atelier (`/entretien`)

Module `src/Modules/Entretien/` (migration `2026_11_16_000050_create_entretien_tables.sql`).

| Fichier | Rôle |
|---|---|
| `RendezVous` | Entité readonly (`fromRow()`, `jour()` / `heure()` du planning, `toListArray()` = ligne du tableau TanStack) |
| `RendezVousRepository` | Tout le SQL (rendez-vous, historique, personnes assignables, modèles du catalogue proposés) ; `ORDER_COLUMNS` = liste blanche du tri |
| `EntretienSchema` | Validation (back-office, API, filtres) ; normalisation du montant « 125 000 » et de l'immatriculation |
| `EntretienAccess` | **Droits**, classe pure testée |
| `EntretienPlanning` | Planning de la semaine, heure de fin, durée lisible : classe pure testée (sans base ni horloge) |
| `EntretienService` | Règles : droits, cohérence créneau / statut, transitions, historique, lien avec une demande, API des sites |
| `EntretienController`, `EntretienApiController` | Écrans et API |
| `EntretienDemoService` | Commande `entretien:seed` (local uniquement, idempotente) |

**Modèle de données**

```
rendez_vous (site_id → sites RESTRICT, statut, type_intervention, prenom, nom, telephone, email,
             vehicule (texte libre), modele_id → modeles SET NULL, immatriculation, kilometrage, annee,
             date_souhaitee, heure_souhaitee, debut_confirme, duree_minutes, agence, description,
             assigne_id → users SET NULL, compte_rendu, montant_facture (FCFA), lead_id → leads SET NULL,
             consentement_at, created_by → users SET NULL)
rendez_vous_events (rendez_vous_id CASCADE, user_id SET NULL, type, payload JSON)   historique, comme lead_events
```

- **Véhicule** : un seul champ texte « marque, modèle » (tout véhicule est accepté à l'atelier, y compris hors catalogue)
  plutôt que deux champs marque / modèle : la ligne « véhicule » du formulaire tient ainsi sur une ligne. Le modèle du catalogue
  est facultatif et limité aux marques affichées par le site du rendez-vous.
- **Jour du planning** = date du créneau confirmé, sinon date souhaitée. `RendezVousRepository::between()` lit deux branches
  indexées (`debut_confirme`, `date_souhaitee`) ; les annulés ne sont pas au planning.
- **Énumérations** (`Shared/Enums`) : `TypeIntervention` (`label()`, `dureeEstimee()`), `StatutRendezVous` (`label()`, `actionLabel()`,
  `nextAllowed()`, `canMoveTo()`). Transitions : DEMANDE → CONFIRMÉ → EN ATELIER → TERMINÉ → RESTITUÉ ; ANNULÉ depuis DEMANDE ou CONFIRMÉ ;
  ABSENT depuis CONFIRMÉ seulement (on n'est absent qu'à un créneau confirmé) ; ANNULÉ et ABSENT se rouvrent (DEMANDE, pour reprogrammer) ;
  TERMINÉ peut revenir EN ATELIER (contrôle final non concluant). Vérifiées par `OpenApiContractTest`.
- **Cohérence** : un rendez-vous CONFIRMÉ ou plus loin a toujours un créneau (« Confirmer » sans créneau reprend la date et l'heure
  souhaitées si les deux sont connues, sinon erreur sur le champ) ; TERMINÉ et RESTITUÉ exigent un compte rendu ; créneau sans durée =
  durée habituelle du type. Création dans le back-office avec un créneau = rendez-vous directement CONFIRMÉ.
- **Historique** (`rendez_vous_events`) : `CREATION` (source SITE / BACKOFFICE / DEMANDE), `STATUT` (de, vers, note), `ASSIGNATION`,
  `CRENEAU` (premier créneau), `REPROGRAMMATION`, `COMPTE_RENDU` (extrait), `MONTANT`, `NOTE`. Les noms des personnes assignées sont
  copiés dans l'événement (lisibles même si le compte disparaît). Heure de l'événement donnée par PHP.
- **Lien avec les demandes** : sur une demande de type SAV, « Créer un rendez-vous » ouvre `/entretien/nouveau?lead=<id>` pré-rempli
  (client, modèle → véhicule, agence, message → besoin, date souhaitée, consentement coché) ; le rendez-vous est forcé sur le site de la
  demande, garde `lead_id`, et un événement `RENDEZ_VOUS` est ajouté à l'historique de la demande. La fiche de la demande liste ses
  rendez-vous d'atelier.

**Droits** (`EntretienAccess` + `Role::canManageEntretien()` / `Role::canDeleteRendezVous()` ; hors périmètre = 404)

| Rôle | Rendez-vous |
|---|---|
| ADMIN | tout, sur tous les sites ; **supprime** un rendez-vous ANNULÉ (effacé avec son historique) |
| MANAGER | crée, confirme, reprogramme, assigne, change le statut, écrit le compte rendu et le montant — sur **ses** sites |
| COMMERCIAL | pareil sur ses sites (c'est son métier au service après-vente) ; suppression → 403 |

Tout autre rendez-vous s'**annule** (statut ANNULÉ) plutôt que d'être supprimé : rien de ce qui est passé à l'atelier ne disparaît.
Personne assignable = compte actif qui a accès au site du rendez-vous (administrateurs compris), vérifié à l'enregistrement.

**Écrans** : `/entretien` = planning de la semaine (lundi → samedi, dimanche seulement s'il porte un rendez-vous, `?semaine=AAAA-MM-JJ`
validé par `DashboardMetrics::weekStart` comme au tableau de bord, pastilles par statut écrites en entier : pointillés = demande sans créneau,
blanc = confirmé, graphite = en atelier, vert = terminé, sable = restitué, barré = absent ; le statut est aussi écrit dans la pastille)
puis la liste (tableau serveur TanStack `entretien-table.js`, même route en JSON avec `Accept: application/json`, filtres site / statut /
type / recherche nom, téléphone, immatriculation sans espaces ni tirets). `/entretien/nouveau` (`?lead=`, `?date=` depuis le « + RDV » d'un
jour du planning) et `/entretien/{id}` : formulaire **sur toute la largeur et sans défilement en 1366 × 768** (mesuré : bas du `<form>`
entre 684 et 760 px selon l'en-tête et les messages d'erreur) — client sur une ligne, véhicule sur une ligne, intervention et souhait
sur une ligne, besoin (et compte rendu) qui remplissent la hauteur ; à droite site, créneau + durée, assignation + montant, note
d'historique, consentement (création) ; boutons alignés à droite ; une colonne sur mobile. Les boutons de statut de l'en-tête soumettent
**le même formulaire** (`form="rdv-form"`, `name="transition"`) : la saisie (compte rendu avant « Terminer », créneau avant « Confirmer »)
est enregistrée puis le statut change, dans une transaction. Historique (et suppression pour un administrateur) sous le formulaire.

**API** : `POST /api/v1/rendez-vous` (mêmes protections que `POST /api/v1/leads` : champ piège `website`, consentement obligatoire,
limites `api_rendez_vous` 5 / 10 min par visiteur et `api_rendez_vous_site` 300 / h par site, compteurs séparés de ceux des demandes ;
date souhaitée obligatoire, ni passée ni à plus d'un an) et `GET /api/v1/entretien/types`. Voir `docs/openapi.json`.

**Tests** : `tests/Unit/Entretien/` — `StatutRendezVousTest` (transitions, libellés), `EntretienSchemaTest`, `EntretienAccessTest`,
`EntretienPlanningTest` (semaine, dimanche, tri par heure, créneau confirmé prioritaire, heure de fin, validation de `?semaine=`) et
`EntretienSiteIsolationTest` (intégration, transaction annulée) : liste, planning, lecture, modification et suppression filtrés par site
(404), suppression réservée à l'administrateur et à un rendez-vous annulé, transition interdite refusée.

## Direction artistique

Inspirée d'un tableau de bord clair et chaleureux (cartes « bento », pilules, chiffres légers), **avec les couleurs RIMCO MOTORS**
(logo et `rimco-motors-site/app/globals.css`).

| Jeton (`@theme` / thème FlyonUI) | Valeur | Rôle |
|---|---|---|
| `primary` | `#E30613` | **Accent unique** : arc de jauge, jour courant, pastille « Nouveau », bouton principal. Blanc dessus : 4,88:1 |
| `primary-deep` | `#7A0309` | Survols, ombre colorée, liens et texte rouge sur fond clair (le rouge vif n'y fait que 4,3:1) |
| `graphite` | `#1C232B` | Emphase : cartes sombres, onglet actif du menu, boutons ronds sombres |
| `ink` | `#15110F` | Texte principal |
| `paper` / `sand` | `#F4F0EB` / `#E7DFD5` | Fond de page (dégradé 135°), puces et zones douces ; `sand-deep` `#D8CCBE` pour une pastille neutre |
| `slate` | `#A9B6C0` | Éléments discrets : pointillés, rayures, graduations (décoratif, jamais porteur d'information) |
| `muted` | `#57524D` | Texte secondaire (5,9:1 sur sable) |
| `field-border` | `#7D8A94` | Bordure des champs (3,5:1) |
| `focus` | `#1D5FD1` | Anneau de focus (blanc sur `.card-dark`) |

- **Règles** : un seul accent rouge, utilisé avec parcimonie ; le graphite pour l'emphase ; la page reste claire (jamais de noir dominant) ;
  le voile rouge du fond (en bas à droite) reste sous 12 %. Cartes : `rounded-card` (28 px), sans bordure, `bg-surface/75`, `shadow-card`.
  Boutons, badges et champs sont des pilules. Titres en graisse 300, micro-étiquettes 12–13 px, séparateurs en pointillés ardoise.
- **Police** : **Outfit** variable (géométrique, graisses 100 à 900 : les grands chiffres légers rendent comme sur la maquette), paquet
  `@fontsource-variable/outfit` (devDependency). `npm run build:fonts` copie le seul `.woff2` latin et la licence (SIL OFL) dans
  `public/assets/fonts/` ; `@font-face` (`font-display: swap`) est dans `app.css` ; le fichier est préchargé dans les deux mises en page
  (l'URL du préchargement doit être identique à celle du `@font-face`, donc sans `?v=`). CSP : `font-src 'self'`, aucun CDN.
- **Rendre un graphique sans style inline** (la CSP interdit `style="…"`, `<style>` et les scripts dans la page) : SVG rendu en PHP, les
  grandeurs variables passent par des **attributs SVG** (`x`, `width`, `height`, `stroke-dasharray`, `transform`), jamais par une classe
  construite. Les couleurs viennent de classes écrites en entier (`fill-primary`, `stroke-slate`…). Les calculs sont dans `DashboardMetrics`.
  Chaque graphique a `role="img"` + `aria-label` complet **et** une légende ou une liste écrite : l'information ne repose jamais sur la couleur
  seule (pastille pleine / hachurée / contour, valeurs en chiffres). Les textes SVG purement décoratifs sont `aria-hidden`.
  En dernier recours (largeur impossible à exprimer en attribut), un petit module JS appliquerait `element.style.x = …` (autorisé par la CSP)
  avec un rendu de secours sans JavaScript : non nécessaire à ce jour.
- **Mouvement** (`@theme` : `animate-rise`, `grow-x`, `grow-y`, `sweep`, `fade-in`) : apparition échelonnée des cartes (`.stagger`, 70 ms par rang via
  `--i`), remplissage des pastilles et des barres (`scaleX` / `scaleY`), balayage de la jauge (rotation + fondu), léger survol des éléments cliquables
  (`translate`). **Seulement `transform` et `opacity`**. Supprimé par `prefers-reduced-motion: reduce` (règle globale de `@layer base`) : tout est alors
  affiché tout de suite, dans son état final.
- **Accessibilité** : un `h1` par page, un `h2` par carte, `aria-current="page"` sur le menu, focus visible partout (3 px), cibles ≥ 44 px sur mobile,
  accordéon natif `<details name="par-site">` (clavier gratuit, un seul volet ouvert), icônes SVG décoratives (`partials/icon.php`, `aria-hidden`).
  Swagger UI écrit son propre `h1` : `api-docs.js` le déclare en titre de niveau 2.

## Notifications (toasts)

- `public/assets/js/core/toast.js` : `toast.success()`, `toast.error()`, `toast.info()`.
- **Action côté serveur suivie d'une redirection** (connexion, déconnexion, changement de statut…) :
  le contrôleur appelle `$session->flash('success'|'error', 'Message')`. La mise en page affiche le message
  avec `data-flash`, et `core/flash-toasts.js` le transforme en toast (il reste visible sans JavaScript).
- **Action en JavaScript** (envoi d'image, chargement d'un tableau) : appeler `toast.*` directement.
- Accessibilité : succès annoncés poliment (`role="status"`), erreurs immédiatement (`role="alert"`),
  pause au survol et au focus, bouton de fermeture, pas d'animation si l'utilisateur les a désactivées.

## Documentation de l'API (OpenAPI + Swagger UI)

- `docs/openapi.json` (OpenAPI 3.1) décrit l'API des sites et les endpoints JSON du back-office.
- `/api-docs` l'affiche avec Swagger UI (copié dans `public/assets/vendor/swagger-ui`, aucun CDN),
  initialisé par `public/assets/js/modules/api-docs.js` (la CSP interdit les scripts dans la page).
- Accès : administrateurs uniquement (403 sinon).
- **Règle** : toute nouvelle route `/api/v1/...` ou endpoint JSON du back-office s'accompagne de sa
  description dans `docs/openapi.json`. `tests/Unit/Docs/OpenApiContractTest.php` vérifie les routes,
  les énumérations (types et statuts) et les colonnes triables.

## Identifiants

UUID **version 7** (RFC 9562), générés en PHP (`App\Shared\Uuid::v7()`), stockés en `CHAR(36)` ASCII.
Ils sont ordonnés dans le temps : les index InnoDB restent compacts, contrairement aux UUID v4.
Un identifiant d'URL invalide donne une 404 (`Request::uuidParam()`), jamais une erreur SQL.

## Sécurité

| Risque | Protection |
|---|---|
| Injection SQL | Requêtes préparées PDO (`ATTR_EMULATE_PREPARES=false`), SQL uniquement dans les Repositories |
| XSS | `e()` sur toute sortie, CSP sans script ni style inline ; textes des sites en Markdown restreint converti avec échappement systématique (`Contenu/Markdown.php`), jamais de HTML saisi recopié |
| CSRF | Jeton par session sur tout POST du back-office (`CsrfMiddleware`) |
| Vol de session | Cookies HttpOnly, SameSite=Lax, Secure en HTTPS, mode strict, régénération à la connexion, expiration après inactivité |
| Force brute | 5 **échecs** de connexion par compte et par IP / 15 min (une connexion réussie remet à zéro), 30 tentatives par IP / 15 min, 20 demandes API / min |
| Mots de passe | **bcrypt, coût 12** (`$2y$12$…`), seule l'empreinte est en base ; 8 caractères minimum (`UserSchema::PASSWORD_MIN`), 72 octets maximum (limite de bcrypt, refusée plutôt que tronquée) ; ré-haché automatiquement si le coût change |
| Énumération des comptes | Même message et même temps de réponse que l'e-mail existe ou non |
| Cloisonnement | Un commercial ne voit que les sites qui lui sont attribués ; sinon 404 |
| Fichiers piégés | Type réel vérifié (finfo), image réencodée en WebP, dimensions limitées, aucun script exécutable dans `media/` |
| Robots sur les formulaires | Champ piège (`website`) : même réponse qu'un humain, rien n'est enregistré |
| Clés API | Seule l'empreinte est stockée ; rotation en une commande |
| Données personnelles | Consentement obligatoire et horodaté (loi ivoirienne n° 2013-450) |

## Performance des images

1. **Navigateur** : l'image est réduite (2560 px max, WebP) avant l'envoi → rapide même en 4G.
2. **Serveur** : versions WebP 400 / 800 / 1200 / 1920 px (jamais agrandies) + aperçu flou de 24 px (LQIP).
3. **Nom = empreinte du contenu** : un fichier ne change jamais d'adresse → cache navigateur / CDN d'un an.
4. **Affichage** : `srcset` + `sizes`, `loading="lazy"`, `decoding="async"`, `width`/`height` (pas de saut de mise en page),
   aperçu flou affiché en dessous pendant le chargement.

Exemple d'affichage côté site, avec la réponse de `GET /api/v1/medias/{id}` :

```php
<span class="media">
    <img class="media__lqip" src="<?= e($m['lqip']) ?>" alt="" aria-hidden="true">
    <img class="media__img" src="<?= e($m['src']) ?>" srcset="<?= e($m['srcset']) ?>"
         sizes="(max-width: 768px) 100vw, 50vw" width="<?= e($m['width']) ?>" height="<?= e($m['height']) ?>"
         alt="<?= e($m['alt']) ?>" loading="lazy" decoding="async">
</span>
```

## Performance

Mesuré le 8 novembre 2026 sur 50 000 demandes (MariaDB 10.4 de XAMPP), temps côté serveur, médiane :

| Écran | Avant | Après |
|---|---|---|
| Tableau de bord (administrateur) | 1 709 ms | 157 ms |
| Demandes, page 1 | 521 ms | 35 ms |
| Demandes, page 200 | 400 ms | 37 ms |
| Demandes triées par client | 434 ms | 33 ms |
| Demandes filtrées par statut | 1 063 ms | 21 ms |
| Recherche « contient » | 8 937 ms | 1 079 ms |

Règles à garder pour les requêtes sur `leads` :

- **Pas de jointure avec `sites` dans une liste triée.** Avec la jointure, MariaDB/MySQL abandonne l'index de tri
  et trie toute la table à chaque page. Le nom du site se lit par sous-requête : `LeadRepository::SITE_NOM`.
- **Pagination par « jointure différée ».** Une sous-requête trouve les identifiants de la page en ne lisant que des
  index, puis on charge les lignes complètes de ces seules demandes. Une page lointaine coûte alors autant que la page 1.
- **Un index par façon de lister** (migration `2026_11_09_000002`) : `(statut, created_at)`, `(site_id, created_at)`,
  `(date_souhaitee)`, `(nom)`. Vérifier avec `EXPLAIN` avant d'en ajouter un : pas de « Using temporary; Using filesort »
  sur une liste paginée.
- **Recherche « contient » (`LIKE '%…%'`)** : aucun index ne peut la servir, elle lit toute la table. Si elle devient
  trop lente, passer à une recherche par début de mot (`LIKE '…%'`, indexable) ou à un index plein texte.

Serveur MySQL/MariaDB : `innodb_buffer_pool_size` doit contenir la table `leads` et ses index (XAMPP est livré avec
16 Mo, trop peu dès quelques dizaines de milliers de demandes ; 256 Mo à 1 Go selon le serveur).

Côté navigateur : les modules JS des tableaux sont préchargés en parallèle (`views/partials/table-modules.php`) au lieu
d'être découverts en cascade, le logo est en WebP 144 px (8,7 Ko au lieu de 26 Ko en PNG) et la page déclare une icône
pour éviter un `/favicon.ico` en 404 traité par PHP à chaque page.

## Styles (Tailwind CSS v4)

| Élément | Emplacement |
|---|---|
| Source | `resources/css/app.css` (seul fichier à modifier) |
| Fichier généré, **versionné** (la production n'a pas Node) | `public/assets/css/admin.css`, minifié |
| Commandes | `npm run build:css` · `npm run watch:css` (voir README) |
| Version | `tailwindcss` et `@tailwindcss/cli` en `4.3.5` exact · `flyonui` en `2.4.1` exact |

- **Détection des classes** : `@import "tailwindcss" source(none)` désactive l'analyse automatique ; seuls les `@source`
  explicites sont lus : `views/`, `src/Modules/*/views/`, `public/assets/js/core/` et `public/assets/js/modules/`.
  `public/assets/js/vendor/` et `public/assets/vendor/` (Swagger UI, qui a son propre CSS) sont exclus.
- **`@theme`** : les jetons de la charte (voir « Direction artistique » plus bas : `primary-deep`, `graphite`, `ink`, `paper`, `sand`, `sand-deep`, `slate`,
  `muted`, `field-border`, `focus`, `success-*`, `error-*`, statuts, `radius-card` 28 px, `shadow-card`, police Outfit, animations). On les utilise en utilitaires :
  `bg-graphite`, `text-muted`, `rounded-card`, `shadow-card`, `fill-primary`…
  Le rouge Rimco (`primary`) est défini dans le thème FlyonUI (voir ci-dessous), pas dans `@theme` : une seule source.
- **`@layer base`** : fond de page (dégradé sur `body::before`), titres en graisse légère, liens rouge profond sans soulignement, `:focus-visible` visible, curseur « main » sur les éléments cliquables
  (Tailwind v4 laisse `cursor: default` sur les boutons) et « interdit » si désactivé, `prefers-reduced-motion`.
- **`@layer components`** (avec `@apply`) : seulement ce qui se répète partout :
  `.field` et `.form` (champs en pilule), `.card` et `.card-dark`, `.icon-btn`, `.nav-pill`, `.alert`, `.badge` (+ une variante par statut), `.th` / `.td`, `.toast` (+ `__icon`, `--success`, `--error`, `--leaving`).
  Les utilitaires maison (`.hatch`, `.stagger`, ajustements de `.btn`) sont dans `@layer utilities`.
  Tout le reste est écrit en classes utilitaires dans les vues et le JavaScript.
- **États portés par des attributs** : `aria-busy` (tableau atténué, via `group` + `group-aria-busy:`), `aria-sort` (icône de tri,
  via `group-aria-[sort=ascending]:`), `aria-current="page"` (menu).
- **La CSP interdit tout style inline** : jamais d'attribut `style` ni de balise `<style>`, uniquement des classes.
- **Règle** : après l'ajout d'une classe Tailwind dans une vue ou un fichier JS, **relancer `npm run build:css`** et
  versionner le CSS généré. Les classes composées par le JS doivent être écrites en entier (table de correspondance,
  voir `BADGE_CLASSES` dans `leads-table.js`), jamais par concaténation.

### FlyonUI (boutons et chargement)

- **Installation** : `@plugin "flyonui" { themes: false; include: button, loading; }` dans `resources/css/app.css`. `include`
  limite le plugin aux deux composants utilisés : sans cela, FlyonUI redéfinirait aussi `.badge`, `.alert`, `.card`, `.toast`…
  qui existent déjà ici. Le JavaScript de FlyonUI n'est **pas** installé (boutons et chargement sont du CSS pur ; aucun CDN).
- **Thème** : un seul thème clair, `rimco` (`@plugin "flyonui/theme"`). `primary` = rouge du logo `#E30613` (texte blanc : 4,88:1, AA ; `#7A0309` au survol),
  `neutral` = graphite `#1C232B`, `info` = bleu de focus `#1d5fd1`, `secondary` `#475467`, `accent` `#0f766e`,
  `success` `#1f7a3d`, `warning` `#8f5806`, `error` `#c9302c`. Texte/fond ≥ 4,5:1 (WCAG AA) pour chaque rôle, en version pleine,
  contour, douce et texte (mesuré dans le navigateur).
- **Ajustements propres au back-office** (en fin de `app.css`, couche `utilities` car FlyonUI y déclare `.btn` et `.loading`) :
  hauteur 44 px sur mobile (y compris `btn-sm`) / 40 px sur ordinateur, anneau de focus 3 px bleu (blanc sur carte sombre), survol rouge profond, curseur « interdit » sur un bouton désactivé,
  balle de chargement immobile avec « réduire les animations ».
- **Quelle classe pour quel bouton** :

| Rôle | Classes | Exemples |
|---|---|---|
| Action principale | `btn btn-primary` (`btn-block` pour pleine largeur) | Se connecter, Enregistrer, Envoyer |
| Action secondaire | `btn btn-outline` | Filtrer, Retour au back-office, Télécharger la spécification, Précédent / Suivant |
| Action discrète | `btn btn-text` | Effacer (filtres), fermeture d'un toast (`btn-square btn-sm`) |
| Sur carte sombre (graphite) | `btn btn-outline btn-sm border-white/50 text-white hover:bg-white/10 hover:text-white` | « Voir les nouvelles demandes » |
| Bouton rond (icône seule) | `icon-btn` + `aria-label` | Se déconnecter, semaine précédente / suivante |
| Autres rôles (prêts à l'emploi) | `btn-secondary`, `btn-accent`, `btn-info`, `btn-success`, `btn-warning`, `btn-error`, variantes `btn-soft`, tailles `btn-xs` à `btn-xl` | Suppression : `btn btn-error` |

  Les variantes non encore utilisées sont gardées dans le CSS par `@source inline(...)` dans `app.css`.
- **Chargement avec le logo RIMCO** (`public/assets/img/rimco-logo.png`, repris de `rimco-motors-site`) :
  - PHP : `<?= $view->partial('partials/loader', ['size' => 'lg', 'label' => 'Chargement…']) ?>` (`views/partials/loader.php`) ;
  - JS : `createLoader({ size, label })` dans `public/assets/js/core/loader.js` (même rendu, mêmes classes) ;
  - tailles `xs`, `sm`, `md` (défaut), `lg`, `xl` : logo + balle `loading loading-ball` ; `role="status"`, texte `sr-only`, logo `alt=""` ;
  - `showButtonLoading(bouton, libellé)` (même fichier) : petite balle dans un bouton + bouton désactivé (envoi d'image) ;
  - tableaux TanStack (`data-table.js`) : chargeur centré (taille `lg`) au premier affichage sans données ; pendant un
    rechargement (`aria-busy="true"`) le tableau est atténué et le chargeur flotte au-dessus, après 200 ms seulement ;
  - **`data-loading-submit`** : attribut à poser sur un `<form>` qui recharge la page (`core/loading-submit.js`, chargé par
    `admin.php` et `guest.php`). À l'envoi : balle dans le bouton + bouton désactivé (pas de double envoi) ; sans effet si un
    autre script annule l'envoi (`preventDefault`), donc jamais de bouton bloqué ; restauré au retour arrière (bfcache) ;
  - **« Réduire les animations »** : la balle de FlyonUI rebondit grâce à une animation écrite *dans* l'image SVG du masque,
    que la règle globale `animation: none` ne peut pas arrêter ; `app.css` la remplace alors par une balle immobile (toujours visible).

## Ordre de développement d'une fonctionnalité

1. Enums (`Shared/Enums`) et entité
2. Migration SQL et Repository
3. Schema (validation)
4. Service (règles métier)
5. Controllers et routes
6. Vues communes (`views/partials`) puis vues du module
7. Tests, puis `composer check`


## Autorisations (lot 1)

`Role` (4 rôles) → `Policy` (rôle → liste de `Permission`, aucun privilège implicite) → vérifié à deux niveaux :
1. route : `CanMiddleware:permission[,permission]` après `AuthMiddleware` (403 + ligne `ACCES_REFUSE` dans `audit_logs`) ;
2. service : `Authorizer::require()` ou les classes `*Access` ; le périmètre (sites) reste vérifié par `User::canAccessSite()` (404 hors périmètre).

Connexion : mot de passe → si MFA active, état « en attente » en session (5 min) → `/login/mfa` → session ouverte. Un rôle qui exige la MFA sans l'avoir est limité à `/compte/mfa` par `AuthMiddleware`.
Tables ajoutées : `user_tokens` (empreintes SHA-256 des liens), `audit_logs` ; colonnes MFA sur `users`. Migration réversible `2026_12_12_000001_roles_audit_mfa.sql` (+ `.down.sql`).


## Prospects (lot 2)

Réception (`LeadService::createFromSite`, une transaction) : formulaire identique < 10 min → identifiant existant ; sinon création (téléphone normalisé, `doublon_de` si même numéro < 30 jours) → essai « à confirmer » si type ESSAI → `AssignmentService::pickAssignee` (règles du site verrouillées `FOR UPDATE`) → statut ATTRIBUE + notification.
Périmètre : `LeadService::ownerScope()` = null (Super Admin, `leads.read_all`) ou l'id du commercial (`leads.read_assigned`), appliqué à la liste, à la fiche, à l'export et aux noms du tableau de bord.
Tables : `lead_activities`, `assignment_rules`, `test_drives` (clé = demande), `notifications` ; colonnes `assigne_id`, `attribue_at`, `prochaine_action(_le)`, `dernier_contact_at`, `motif_perte`, `doublon_de` sur `leads`. Migration réversible `2026_12_12_000002_prospects.sql` (+ `.down.sql`).
