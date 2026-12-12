<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use DateTimeImmutable;

/**
 * Contenu de démonstration (commande contenu:seed), réservé à l'environnement local.
 *
 * Pour chaque site (sauf les sites de test dont le code finit par « -test ») : 4 pages publiées (À propos, Services,
 * Location, Contact) et 5 articles : lancement d'un modèle, promotion de fin d'année liée à un modèle du catalogue
 * (si le catalogue de démonstration est chargé), portes ouvertes à Abidjan (avec date de fin), conseil d'entretien,
 * et une actualité PLANIFIÉE (publiée dans 10 jours) pour montrer la planification.
 *
 * Idempotent : un article ou une page dont le slug existe déjà sur le site est conservé tel quel (y compris les
 * modifications faites à la main). Les coordonnées (téléphone, adresse) sont fictives, à remplacer.
 */
final class ContenuDemoService
{
    /**
     * Personnalisation par code de site : nom affiché, modèle lancé et modèle en promotion (slugs marque/modèle du catalogue).
     */
    private const array MARQUES = [
        'kia' => [
            'nom' => 'Kia',
            'lancement' => ['kia', 'sorento', 'Sorento', 'le grand SUV sept places de Kia'],
            'promo' => ['kia', 'sportage', 'Sportage', 1_500_000],
        ],
        'greatwall' => [
            'nom' => 'Great Wall et Haval',
            'lancement' => ['haval', 'jolion', 'Haval Jolion Hybride', 'le SUV urbain hybride de Haval'],
            'promo' => ['haval', 'h6', 'Haval H6', 1_200_000],
        ],
    ];

    private const array DEFAUT = [
        'nom' => 'RIMCO MOTORS',
        'lancement' => ['kia', 'sportage', 'Kia Sportage Hybride', 'le SUV familial hybride de Kia'],
        'promo' => ['kia', 'picanto', 'Kia Picanto', 800_000],
    ];

    private const array MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly PageRepository $pages,
        private readonly SiteRepository $sites,
        private readonly Database $db,
    ) {}

    /**
     * @return array{sites: int, articles: int, pages: int} éléments créés par cet appel
     */
    public function seed(string $environment, ?DateTimeImmutable $now = null): array
    {
        if ($environment !== 'local') {
            throw new HttpException(403, "contenu:seed est réservé à l'environnement local (APP_ENV=local).", 'FORBIDDEN');
        }

        $now ??= new DateTimeImmutable();
        $counts = ['sites' => 0, 'articles' => 0, 'pages' => 0];
        $sites = array_values(array_filter($this->sites->all(), static fn(Site $site): bool => !str_ends_with($site->code, '-test')));

        $this->db->transaction(function () use ($sites, $now, &$counts): void {
            foreach ($sites as $site) {
                ++$counts['sites'];

                foreach ($this->pagesFor($site) as $ordre => [$slug, $titre, $seo, $description, $corps]) {
                    if ($this->pages->findIdBySlug($site->id, $slug) !== null) {
                        continue;
                    }

                    $this->pages->create([
                        'site' => $site->id,
                        'slug' => $slug,
                        'titre' => $titre,
                        'corps' => $corps,
                        'seoTitre' => $seo,
                        'metaDescription' => $description,
                        'image' => null,
                        'ordre' => ($ordre + 1) * 10,
                    ], null, StatutPublication::Publie);
                    ++$counts['pages'];
                }

                foreach ($this->articlesFor($site, $now) as $article) {
                    if ($this->articles->findIdBySlug($site->id, $article['slug']) !== null) {
                        continue;
                    }

                    $this->articles->create([...$article, 'site' => $site->id, 'image' => null], null, StatutPublication::Publie);
                    ++$counts['articles'];
                }
            }
        });

        return $counts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function articlesFor(Site $site, DateTimeImmutable $now): array
    {
        $config = self::MARQUES[$site->code] ?? self::DEFAUT;
        [$lMarque, $lModele, $lNom, $lAccroche] = $config['lancement'];
        [$pMarque, $pModele, $pNom, $pRemise] = $config['promo'];
        $remise = number_format($pRemise, 0, ',', ' ');
        $finAnnee = $now->format('Y') . '-12-31 23:59:00';

        if ($finAnnee <= $now->format('Y-m-d H:i:s')) {
            $finAnnee = ((int) $now->format('Y') + 1) . '-12-31 23:59:00';
        }

        // Portes ouvertes : le premier samedi au moins 14 jours plus tard, de 9 h à 18 h (l'article expire à la fermeture).
        $samedi = $now->modify('+13 days')->modify('next saturday');
        $jourPortes = 'samedi ' . $samedi->format('j') . ' ' . self::MOIS[(int) $samedi->format('n') - 1];
        $marque = $config['nom'];

        return [
            [
                'type' => TypeArticle::Actualite,
                'slug' => 'lancement-' . $lModele,
                'titre' => sprintf('Le %s arrive en Côte d\'Ivoire', $lNom),
                'chapo' => sprintf('Découvrez %s dans nos showrooms d\'Abidjan : essais dès cette semaine, premières livraisons avant la fin du mois.', $lAccroche),
                'corps' => <<<MD
                    Nous sommes heureux d'annoncer l'arrivée du **{$lNom}** chez {$site->nom}.

                    ## Ce qui change
                    - Un design entièrement revu, plus moderne
                    - Des équipements de sécurité de série : freinage d'urgence, aide au maintien de voie
                    - Une garantie constructeur valable dans tout notre réseau

                    ## Essayez-le
                    Les essais sont ouverts du lundi au samedi dans notre showroom de Marcory. Réservez votre créneau sur la page
                    [essai gratuit](/essai) ou appelez-nous au [+225 27 20 00 00 00](tel:+2252720000000).
                    MD,
                'publieLe' => $now->modify('-20 days')->format('Y-m-d 09:00:00'),
                'finLe' => null,
                'modele' => $this->modeleFor($site, $lMarque, $lModele),
            ],
            [
                'type' => TypeArticle::Promotion,
                'slug' => 'offre-fin-annee-' . $pModele,
                'titre' => sprintf('Fin d\'année : jusqu\'à %s FCFA de remise sur le %s', $remise, $pNom),
                'chapo' => sprintf('Jusqu\'au 31 décembre, profitez d\'une remise exceptionnelle et de l\'entretien offert la première année sur le %s.', $pNom),
                'corps' => <<<MD
                    Pour finir l'année en beauté, {$site->nom} vous propose une **offre exceptionnelle** sur le {$pNom}.

                    ## L'offre
                    1. Jusqu'à **{$remise} FCFA de remise** selon la version
                    2. Première année d'entretien offerte
                    3. Reprise de votre ancien véhicule au meilleur prix

                    Offre valable jusqu'au 31 décembre, dans la limite des stocks disponibles, pour toute commande signée en concession.
                    *Voir conditions en showroom.*
                    MD,
                'publieLe' => $now->modify('-6 days')->format('Y-m-d 08:00:00'),
                'finLe' => $finAnnee,
                'modele' => $this->modeleFor($site, $pMarque, $pModele),
            ],
            [
                'type' => TypeArticle::Evenement,
                'slug' => 'portes-ouvertes-abidjan',
                'titre' => sprintf('Portes ouvertes %s à Abidjan le %s', $marque, $jourPortes),
                'chapo' => 'Toute la gamme exposée, des essais sans rendez-vous et des offres réservées aux visiteurs, de 9 h à 18 h.',
                'corps' => <<<MD
                    Rendez-vous le **{$jourPortes}** dans notre showroom de Marcory (Abidjan) pour une journée portes ouvertes.

                    ## Au programme
                    - Toute la gamme {$marque} exposée
                    - Essais sans rendez-vous
                    - Offres de financement réservées aux visiteurs
                    - Animations pour les enfants

                    Entrée libre de 9 h à 18 h. Plus d'informations au [+225 27 20 00 00 00](tel:+2252720000000).
                    MD,
                'publieLe' => $now->modify('-2 days')->format('Y-m-d 10:00:00'),
                'finLe' => $samedi->format('Y-m-d 18:00:00'),
                'modele' => null,
            ],
            [
                'type' => TypeArticle::Conseil,
                'slug' => 'entretien-saison-des-pluies',
                'titre' => 'Saison des pluies : 5 contrôles pour rouler en sécurité',
                'chapo' => 'Pneus, essuie-glaces, freins, éclairage, climatisation : nos techniciens vous expliquent quoi vérifier avant les grosses pluies.',
                'corps' => <<<MD
                    Les routes mouillées d'Abidjan demandent un véhicule en parfait état. Voici les **5 points** que nos techniciens
                    contrôlent en priorité.

                    ## Les contrôles essentiels
                    1. **Pneus** : profondeur des sculptures d'au moins 1,6 mm et pression adaptée
                    2. **Essuie-glaces** : à remplacer dès qu'ils laissent des traces
                    3. **Freins** : plaquettes et liquide de frein
                    4. **Éclairage** : phares, feux de croisement et antibrouillards
                    5. **Climatisation** : indispensable pour désembuer le pare-brise

                    ### Un doute ?
                    Prenez rendez-vous à l'atelier : le contrôle de ces 5 points est *gratuit* pendant tout le mois.
                    MD,
                'publieLe' => $now->modify('-35 days')->format('Y-m-d 08:30:00'),
                'finLe' => null,
                'modele' => null,
            ],
            [
                'type' => TypeArticle::Actualite,
                'slug' => 'horaires-atelier-fetes',
                'titre' => 'Horaires de l\'atelier pendant les fêtes',
                'chapo' => 'L\'atelier reste ouvert pendant les fêtes de fin d\'année, avec des horaires aménagés.',
                'corps' => <<<MD
                    Pendant les fêtes, notre atelier reste ouvert pour l'entretien et les réparations.

                    - Du lundi au vendredi : 8 h – 17 h
                    - Le samedi : 8 h – 12 h
                    - Fermé les 25 décembre et 1er janvier
                    MD,
                // Planifié : invisible pour les sites jusqu'à cette date
                'publieLe' => $now->modify('+10 days')->format('Y-m-d 08:00:00'),
                'finLe' => null,
                'modele' => null,
            ],
        ];
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string}> slug, titre, titre SEO, description, corps
     */
    private function pagesFor(Site $site): array
    {
        $marque = (self::MARQUES[$site->code] ?? self::DEFAUT)['nom'];
        $email = 'contact@' . $site->domaine;

        return [
            ['a-propos', 'À propos', sprintf('%s, distributeur officiel en Côte d\'Ivoire', $site->nom), sprintf('%s : vente de véhicules neufs, entretien et location à Abidjan.', $site->nom), <<<MD
                **{$site->nom}** fait partie du groupe RIMCO MOTORS, distributeur automobile en Côte d'Ivoire.

                ## Notre mission
                Vous accompagner à chaque étape : choix du véhicule, financement, entretien et revente.

                ## Nos engagements
                - Des véhicules neufs garantis par le constructeur
                - Des techniciens formés par {$marque}
                - Des pièces d'origine disponibles rapidement
                MD],
            ['services', 'Nos services', 'Vente, financement, entretien et pièces', 'Vente de véhicules neufs, solutions de financement, atelier agréé et pièces d\'origine à Abidjan.', <<<MD
                ## Vente de véhicules neufs
                Toute la gamme {$marque}, avec des conseillers pour vous guider. [Voir les modèles](/modeles).

                ## Financement
                Crédit classique ou location avec option d'achat, en partenariat avec les principales banques ivoiriennes.

                ## Atelier et pièces d'origine
                - Entretien constructeur et diagnostic électronique
                - Carrosserie et peinture
                - Pièces d'origine garanties
                MD],
            ['location', 'Location de véhicules', 'Location courte et longue durée à Abidjan', 'Louez un véhicule récent à la journée, au mois ou en longue durée, avec ou sans chauffeur.', <<<MD
                Besoin d'un véhicule pour quelques jours ou plusieurs mois ? Nous louons des véhicules récents et entretenus dans notre atelier.

                ## Nos formules
                - **Courte durée** : à la journée ou à la semaine
                - **Longue durée** : de 12 à 48 mois, entretien compris
                - **Avec chauffeur** : pour vos déplacements professionnels

                Demandez un devis sur la page [location](/location/devis) ou par e-mail à [{$email}](mailto:{$email}).
                MD],
            ['contact', 'Contact', sprintf('Contacter %s', $site->nom), 'Showroom, atelier et service client : adresse, horaires et numéros de téléphone.', <<<MD
                ## Showroom et atelier
                Zone 4, Marcory — Abidjan, Côte d'Ivoire

                ## Horaires
                - Du lundi au vendredi : 8 h – 18 h
                - Le samedi : 9 h – 13 h

                ## Nous joindre
                - Téléphone : [+225 27 20 00 00 00](tel:+2252720000000)
                - E-mail : [{$email}](mailto:{$email})
                MD],
        ];
    }

    /**
     * Modèle du catalogue lié à une promotion, seulement s'il existe et appartient à une marque affichée par le site.
     */
    private function modeleFor(Site $site, string $marqueSlug, string $modeleSlug): ?string
    {
        $id = $this->articles->findModeleId($marqueSlug, $modeleSlug);

        return $id !== null && $this->articles->modeleBelongsToSite($id, $site->id) ? $id : null;
    }
}
