<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;

/**
 * Catalogue de démonstration (commande catalogue:seed), réservé à l'environnement local.
 *
 * Idempotent : une marque ou un modèle déjà présent (même slug) est conservé tel quel — y compris les modifications
 * faites à la main dans le back-office — et ses versions ne sont pas recréées. Relancer la commande ne crée donc
 * jamais de doublon ; seules les liaisons manquantes aux sites sont ajoutées.
 *
 * Prix : ordres de grandeur plausibles du marché ivoirien (FCFA, TTC), à remplacer par les tarifs officiels.
 */
final class CatalogueDemoService
{
    /**
     * slug de marque → [nom, codes de sites, description, modèles].
     * Modèle : [slug, nom, catégorie, accroche, description, versions].
     * Version : [nom, prix (null = sur demande), carburant, boîte, motorisation, ch, places, équipements].
     */
    private const array CATALOGUE = [
        'kia' => ['Kia', ['kia'], 'Constructeur coréen : citadines, SUV et utilitaires garantis 7 ans.', [
            ['picanto', 'Picanto', 'CITADINE', 'La citadine agile pour Abidjan', 'Compacte, économique et bien équipée : idéale pour la ville.', [
                ['1.2 MPI BVM Base', 9_900_000, 'ESSENCE', 'MANUELLE', '1.2 MPI 4 cylindres', 84, 5, "Climatisation\nBluetooth\nDirection assistée"],
                ['1.2 MPI BVA GT-Line', 11_900_000, 'ESSENCE', 'AUTOMATIQUE', '1.2 MPI 4 cylindres', 84, 5, "Climatisation automatique\nÉcran tactile 8 pouces\nCaméra de recul\nJantes alliage 16 pouces"],
            ]],
            ['sportage', 'Sportage', 'SUV', 'Le SUV familial au design audacieux', 'Cinquième génération : double écran incurvé, aides à la conduite et transmission intégrale en option.', [
                ['1.6 T-GDI BVA Active', 24_900_000, 'ESSENCE', 'AUTOMATIQUE', '1.6 T-GDI', 180, 5, "Climatisation bizone\nÉcran 12,3 pouces\nCaméra de recul\nRégulateur de vitesse"],
                ['2.0 CRDi BVA AWD Premium', 31_500_000, 'DIESEL', 'AUTOMATIQUE', '2.0 CRDi', 186, 5, "Transmission intégrale\nSièges cuir chauffants\nToit panoramique\nAide au maintien de voie"],
                ['1.6 T-GDI Hybride GT-Line', 34_900_000, 'HYBRIDE', 'AUTOMATIQUE', '1.6 T-GDI HEV', 230, 5, "Double écran incurvé\nSon Harman Kardon\nCaméra 360°\nHayon électrique"],
            ]],
            ['sorento', 'Sorento', 'SUV', 'Sept places, sans compromis', 'Le grand SUV de Kia : sept vraies places, motorisations diesel ou hybride rechargeable.', [
                ['2.2 CRDi BVA 7 places Active', 38_500_000, 'DIESEL', 'AUTOMATIQUE', '2.2 CRDi', 194, 7, "7 places\nClimatisation trizone\nÉcran 12,3 pouces"],
                ['1.6 T-GDI PHEV AWD Premium', null, 'HYBRIDE', 'AUTOMATIQUE', '1.6 T-GDI hybride rechargeable', 265, 7, "Hybride rechargeable\nTransmission intégrale\nAffichage tête haute"],
            ]],
            ['k2700', 'K2700', 'UTILITAIRE', 'Le camion léger qui travaille dur', 'Plateau ou benne, charge utile de 1,3 tonne : l\'utilitaire des professionnels.', [
                ['2.7 Diesel Cabine simple plateau', 14_500_000, 'DIESEL', 'MANUELLE', '2.7 Diesel', 80, 3, "Plateau ridelles\nDirection assistée"],
                ['2.7 Diesel Double cabine', 16_200_000, 'DIESEL', 'MANUELLE', '2.7 Diesel', 80, 6, "Double cabine 6 places\nClimatisation"],
            ]],
        ]],
        'haval' => ['Haval', ['greatwall'], 'Les SUV du groupe Great Wall Motor.', [
            ['jolion', 'Jolion', 'SUV', 'Le SUV urbain connecté', 'SUV compact généreusement équipé, en essence ou hybride.', [
                ['1.5T DCT Active', 15_900_000, 'ESSENCE', 'AUTOMATIQUE', '1.5 turbo', 150, 5, "Écran 10,25 pouces\nCaméra de recul\nClimatisation automatique"],
                ['1.5 HEV Supreme', 19_500_000, 'HYBRIDE', 'AUTOMATIQUE', '1.5 hybride', 190, 5, "Affichage tête haute\nChargeur sans fil\nCaméra 360°"],
            ]],
            ['h6', 'H6', 'SUV', 'Le best-seller familial', 'Grand coffre, finitions soignées et aides à la conduite de série.', [
                ['2.0T DCT Premium', 22_900_000, 'ESSENCE', 'AUTOMATIQUE', '2.0 turbo', 204, 5, "Toit ouvrant panoramique\nSièges électriques\nAide au stationnement"],
                ['1.5 HEV Supreme+', 26_900_000, 'HYBRIDE', 'AUTOMATIQUE', '1.5 hybride', 243, 5, "Caméra 360°\nRégulateur adaptatif\nSièges ventilés"],
            ]],
            ['h9', 'H9', 'SUV', 'Le vrai 4x4 sept places', 'Châssis échelle, transmission intégrale et sept places : pour toutes les routes de Côte d\'Ivoire.', [
                ['2.0T 4WD Luxury', 32_900_000, 'ESSENCE', 'AUTOMATIQUE', '2.0 turbo', 218, 7, "Transmission 4x4 avec réducteur\nSièges cuir\n7 places"],
                ['2.4 Diesel 4WD Ultra', 36_500_000, 'DIESEL', 'AUTOMATIQUE', '2.4 Diesel', 184, 7, "Blocage de différentiel\nToit ouvrant\nSon Infinity"],
            ]],
        ]],
        'great-wall' => ['Great Wall', ['greatwall'], 'Pick-up robustes pour le travail et les loisirs.', [
            ['poer', 'Poer', 'PICKUP', 'Le pick-up double cabine haut de gamme', 'Confort de SUV, capacité de remorquage de 3 tonnes.', [
                ['2.0 Diesel 4x2 Commercial', 17_900_000, 'DIESEL', 'MANUELLE', '2.0 Diesel', 150, 5, "Double cabine\nClimatisation\nBenne protégée"],
                ['2.0 Diesel 4x4 BVA Luxury', 22_500_000, 'DIESEL', 'AUTOMATIQUE', '2.0 Diesel', 163, 5, "Transmission 4x4\nÉcran 9 pouces\nCaméra de recul\nSièges cuir"],
            ]],
            ['wingle-7', 'Wingle 7', 'PICKUP', 'Le pick-up des professionnels', 'Simple et fiable, avec une charge utile d\'une tonne.', [
                ['2.0 Diesel 4x2 Simple cabine', 12_900_000, 'DIESEL', 'MANUELLE', '2.0 Diesel', 143, 2, "Simple cabine\nDirection assistée"],
                ['2.0 Diesel 4x4 Double cabine', 15_400_000, 'DIESEL', 'MANUELLE', '2.0 Diesel', 143, 5, "Transmission 4x4\nClimatisation"],
            ]],
            ['wingle-5', 'Wingle 5', 'PICKUP', 'L\'essentiel, à petit prix', 'Pick-up économique pour les flottes d\'entreprise.', [
                ['2.0 Diesel 4x2 Double cabine', 11_500_000, 'DIESEL', 'MANUELLE', '2.0 Diesel', 136, 5, "Double cabine\nRadio Bluetooth"],
                ['2.0 Diesel 4x4 Double cabine', 13_200_000, 'DIESEL', 'MANUELLE', '2.0 Diesel', 136, 5, "Transmission 4x4\nClimatisation"],
            ]],
        ]],
    ];

    public function __construct(
        private readonly MarqueRepository $marques,
        private readonly ModeleRepository $modeles,
        private readonly VersionRepository $versions,
        private readonly SiteRepository $sites,
        private readonly Database $db,
    ) {}

    /**
     * @return array{marques: int, modeles: int, versions: int, liaisons: int} éléments créés par cet appel
     */
    public function seed(string $environment): array
    {
        if ($environment !== 'local') {
            throw new HttpException(403, "catalogue:seed est réservé à l'environnement local (APP_ENV=local).", 'FORBIDDEN');
        }

        $sitesByCode = [];

        foreach ($this->sites->all() as $site) {
            $sitesByCode[$site->code] = $site->id;
        }

        // Le site « vitrine » du groupe (rimco-motors.com) affiche toutes les marques.
        $groupe = array_values(array_filter(
            $sitesByCode,
            static fn(string $code): bool => str_starts_with($code, 'rimco'),
            ARRAY_FILTER_USE_KEY,
        ));
        $counts = ['marques' => 0, 'modeles' => 0, 'versions' => 0, 'liaisons' => 0];

        $this->db->transaction(function () use ($sitesByCode, $groupe, &$counts): void {
            $ordreMarque = 0;

            foreach (self::CATALOGUE as $slug => [$nom, $siteCodes, $description, $modeles]) {
                $marqueId = $this->marques->findIdBySlug($slug);

                if ($marqueId === null) {
                    $marqueId = $this->marques->create([
                        'slug' => $slug,
                        'nom' => $nom,
                        'logo' => null,
                        'description' => $description,
                        'ordre' => $ordreMarque,
                        'actif' => true,
                    ]);
                    ++$counts['marques'];
                }

                $ordreMarque += 10;
                $siteIds = $groupe;

                foreach ($siteCodes as $code) {
                    if (isset($sitesByCode[$code])) {
                        $siteIds[] = $sitesByCode[$code];
                    }
                }
                $existing = $this->marques->find($marqueId)->siteIds ?? [];

                foreach (array_unique($siteIds) as $siteId) {
                    if (!in_array($siteId, $existing, true)) {
                        $this->marques->linkSite($marqueId, $siteId);
                        ++$counts['liaisons'];
                    }
                }

                $this->seedModeles($marqueId, $modeles, $counts);
            }
        });

        return $counts;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: list<array<int, mixed>>}> $modeles
     * @param array{marques: int, modeles: int, versions: int, liaisons: int}                                 $counts
     */
    private function seedModeles(string $marqueId, array $modeles, array &$counts): void
    {
        foreach ($modeles as $index => [$slug, $nom, $categorie, $accroche, $description, $versions]) {
            if ($this->modeles->findIdBySlug($marqueId, $slug) !== null) {
                continue;
            }

            $modeleId = $this->modeles->create([
                'marque' => $marqueId,
                'slug' => $slug,
                'nom' => $nom,
                'categorie' => CategorieVehicule::from($categorie),
                'accroche' => $accroche,
                'description' => $description,
                'image' => null,
                'ordre' => $index * 10,
            ], StatutPublication::Publie);
            ++$counts['modeles'];

            foreach ($versions as $ordre => $version) {
                $this->versions->create($modeleId, [
                    'nom' => $version[0],
                    'prix' => $version[1],
                    'carburant' => Carburant::from((string) $version[2]),
                    'boite' => Boite::from((string) $version[3]),
                    'motorisation' => $version[4],
                    'puissanceCh' => $version[5],
                    'places' => $version[6],
                    'equipements' => $version[7],
                    'ordre' => $ordre * 10,
                    'actif' => true,
                ]);
                ++$counts['versions'];
            }
        }
    }
}
