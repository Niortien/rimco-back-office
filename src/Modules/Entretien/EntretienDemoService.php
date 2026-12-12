<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;
use DateInterval;
use DateTimeImmutable;

/**
 * Rendez-vous d'atelier de démonstration (commande entretien:seed), réservés à l'environnement local.
 *
 * 25 rendez-vous répartis entre la semaine dernière, la semaine en cours et la suivante, sur les sites « kia » et
 * « greatwall » (à défaut : les sites existants, sauf « *-test »). Le statut suit la date : passé = restitué, terminé,
 * absent ou annulé ; aujourd'hui = en atelier ou confirmé ; à venir = confirmé ou simple demande.
 *
 * Idempotent : un rendez-vous dont l'immatriculation existe déjà sur le site est conservé tel quel.
 */
final class EntretienDemoService
{
    /**
     * [écart en jours avec aujourd'hui, heure, type, prénom, nom, véhicule (texte), immatriculation, km, année, statut forcé|null]
     * Les lignes paires vont sur Kia, les impaires sur Great Wall.
     */
    private const array RENDEZ_VOUS = [
        [-9, '08:00', 'REVISION', 'Kouamé', 'Konan', 'Kia Sportage', '4521 GH 01', 48_200, 2021, null],
        [-9, '10:30', 'VIDANGE', 'Aya', 'Traoré', 'Haval H6', '1187 JK 01', 22_400, 2023, null],
        [-8, '09:00', 'FREINAGE', 'Yao', 'Kouassi', 'Kia Picanto', '7832 FB 01', 61_000, 2019, 'ABSENT'],
        [-8, '14:00', 'DIAGNOSTIC', 'Adjoua', 'Bamba', 'Great Wall Poer', '3390 HC 01', 35_700, 2022, null],
        [-7, '08:30', 'PNEUS', 'Koffi', "N'Guessan", 'Kia Sorento', '6604 GA 01', 74_900, 2020, null],
        [-7, '11:00', 'CARROSSERIE', 'Aminata', 'Diallo', 'Haval Jolion', '2215 JD 01', 12_300, 2024, 'ANNULE'],
        [-6, '09:30', 'GARANTIE', 'Fatou', 'Coulibaly', 'Kia Seltos', '9081 HE 01', 18_800, 2024, null],
        [-5, '08:00', 'REVISION', 'Ibrahim', 'Ouattara', 'Great Wall Wingle 7', '5476 FK 01', 88_100, 2020, null],
        [-3, '10:00', 'CLIMATISATION', 'Mariam', 'Touré', 'Kia Rio', '1349 GD 01', 53_600, 2021, 'TERMINE'],
        [-2, '08:30', 'RAPPEL', 'Seydou', 'Assi', 'Haval H6', '8823 JB 01', 9_400, 2025, null],
        [-1, '09:00', 'VIDANGE', 'Awa', 'Kouadio', 'Kia Sportage', '4012 HH 01', 31_000, 2023, 'TERMINE'],
        [-1, '15:00', 'DIAGNOSTIC', 'Konan', 'Soro', 'Great Wall Poer', '6758 GF 01', 57_250, 2021, null],
        [0, '08:00', 'REVISION', 'Affoué', 'Gnagne', 'Kia K2700', '3021 FC 01', 112_000, 2018, 'EN_ATELIER'],
        [0, '09:30', 'FREINAGE', 'Moussa', 'Diabaté', 'Haval Jolion', '7745 JA 01', 27_900, 2023, 'EN_ATELIER'],
        [0, '14:30', 'PNEUS', 'Nadège', 'Aka', 'Kia Picanto', '2296 HB 01', 40_100, 2022, 'CONFIRME'],
        [1, '08:30', 'GARANTIE', 'Serge', 'Zadi', 'Great Wall Wingle 5', '9930 GC 01', 15_600, 2024, 'CONFIRME'],
        [1, '11:00', 'VIDANGE', 'Christelle', 'Tano', 'Kia Seltos', '5168 JE 01', 20_050, 2024, 'CONFIRME'],
        [2, '09:00', 'CARROSSERIE', 'Franck', 'Boni', 'Haval H9', '1473 HD 01', 33_300, 2023, 'CONFIRME'],
        [2, '10:00', 'DIAGNOSTIC', 'Brice', 'Séka', 'Kia Sorento', '8610 GB 01', 69_400, 2020, 'DEMANDE'],
        [3, '08:00', 'REVISION', 'Estelle', 'Yao', 'Great Wall Poer', '4407 FA 01', 44_800, 2022, 'CONFIRME'],
        [4, '14:00', 'CLIMATISATION', 'Ousmane', 'Koné', 'Kia Sportage', '2734 JC 01', 26_700, 2023, 'DEMANDE'],
        [5, '09:30', 'RAPPEL', 'Salimata', 'Bamba', 'Haval H6', '6189 HF 01', 11_200, 2025, 'DEMANDE'],
        [7, '08:30', 'REVISION', 'Yves', 'Kouassi', 'Kia Rio', '3856 GE 01', 59_900, 2021, 'DEMANDE'],
        [8, '10:00', 'PNEUS', 'Armand', 'Traoré', 'Great Wall Wingle 7', '7092 FD 01', 97_500, 2019, 'CONFIRME'],
        [10, '09:00', 'GARANTIE', 'Josiane', 'Coulibaly', 'Kia Picanto', '1628 JF 01', 8_300, 2025, 'DEMANDE'],
    ];

    private const array AGENCES = ['Atelier Marcory – Zone 4', 'Atelier Cocody – Riviera', 'Atelier Yopougon'];

    private const array DESCRIPTIONS = [
        'REVISION' => 'Révision des %d 000 km selon le carnet constructeur.',
        'VIDANGE' => 'Vidange moteur et remplacement du filtre à huile.',
        'DIAGNOSTIC' => 'Voyant moteur allumé depuis quelques jours, perte de puissance en côte.',
        'FREINAGE' => 'Bruit de frottement au freinage, à l\'avant.',
        'PNEUS' => 'Remplacement des 4 pneus et parallélisme.',
        'CLIMATISATION' => 'La climatisation ne refroidit plus assez.',
        'CARROSSERIE' => 'Pare-chocs arrière enfoncé après un accrochage sur un parking.',
        'GARANTIE' => 'Vitre électrique conducteur bloquée : prise en charge sous garantie.',
        'RAPPEL' => 'Campagne de rappel constructeur reçue par courrier.',
        'AUTRE' => 'Contrôle général avant un long trajet.',
    ];

    private const array COMPTES_RENDUS = [
        'REVISION' => 'Révision effectuée : huile, filtres (huile, air, habitacle), bougies contrôlées. Plaquettes avant à 40 %.',
        'VIDANGE' => 'Vidange faite (huile 5W30), filtre à huile remplacé. Prochaine vidange dans 10 000 km.',
        'DIAGNOSTIC' => 'Lecture des codes défaut : sonde lambda amont remplacée, défaut effacé, essai routier concluant.',
        'FREINAGE' => 'Disques et plaquettes avant remplacés, liquide de frein purgé.',
        'PNEUS' => '4 pneus 225/60 R17 montés, équilibrage et géométrie réalisés.',
        'CLIMATISATION' => 'Recharge du circuit de climatisation et remplacement du filtre d\'habitacle.',
        'CARROSSERIE' => 'Pare-chocs redressé et repeint, capteurs de recul recalibrés.',
        'GARANTIE' => 'Moteur de lève-vitre remplacé sous garantie, sans frais pour le client.',
        'RAPPEL' => 'Mise à jour du calculateur effectuée dans le cadre du rappel constructeur.',
        'AUTRE' => 'Contrôle général sans anomalie.',
    ];

    private const array MONTANTS = [
        'REVISION' => 185_000, 'VIDANGE' => 65_000, 'DIAGNOSTIC' => 145_000, 'FREINAGE' => 210_000, 'PNEUS' => 480_000,
        'CLIMATISATION' => 95_000, 'CARROSSERIE' => 350_000, 'GARANTIE' => 0, 'RAPPEL' => 0, 'AUTRE' => 25_000,
    ];

    public function __construct(
        private readonly RendezVousRepository $rendezVous,
        private readonly SiteRepository $sites,
        private readonly Database $db,
    ) {}

    /**
     * @return array{rendezVous: int, ignores: int} rendez-vous créés / déjà présents
     */
    public function seed(string $environment, ?DateTimeImmutable $now = null): array
    {
        if ($environment !== 'local') {
            throw new HttpException(403, "entretien:seed est réservé à l'environnement local (APP_ENV=local).", 'FORBIDDEN');
        }

        $sites = $this->demoSites();

        if ($sites === []) {
            throw new HttpException(409, "Aucun site : créer d'abord un site (site:create).", 'NO_SITE');
        }

        $now ??= new DateTimeImmutable();
        $counts = ['rendezVous' => 0, 'ignores' => 0];

        $this->db->transaction(function () use ($sites, $now, &$counts): void {
            foreach (self::RENDEZ_VOUS as $i => $line) {
                $site = $sites[$i % count($sites)];

                if ($this->rendezVous->existsWithImmatriculation($site->id, $line[6])) {
                    ++$counts['ignores'];
                    continue;
                }

                $this->createOne($site, $i, $line, $now);
                ++$counts['rendezVous'];
            }
        });

        return $counts;
    }

    /**
     * @param array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: int, 8: int, 9: string|null} $line
     */
    private function createOne(Site $site, int $i, array $line, DateTimeImmutable $now): void
    {
        [$offset, $heure, $typeValue, $prenom, $nom, $vehicule, $immatriculation, $km, $annee, $forced] = $line;
        $type = TypeIntervention::from($typeValue);
        $day = $now->setTime(0, 0)->add(new DateInterval('P' . abs($offset) . 'D'));

        if ($offset < 0) {
            $day = $now->setTime(0, 0)->sub(new DateInterval('P' . abs($offset) . 'D'));
        }

        // L'atelier est fermé le dimanche : rendez-vous passé avancé au samedi, rendez-vous à venir décalé au lundi
        // (le statut, qui dépend du passé ou du futur, reste ainsi cohérent avec la date).
        if ($day->format('N') === '7') {
            $day = $offset < 0 ? $day->sub(new DateInterval('P1D')) : $day->add(new DateInterval('P1D'));
        }

        $statut = $forced !== null ? StatutRendezVous::from($forced) : ($offset < 0 ? StatutRendezVous::Restitue : StatutRendezVous::Demande);
        $confirme = $statut !== StatutRendezVous::Demande && $statut !== StatutRendezVous::Annule;
        $termine = in_array($statut, [StatutRendezVous::Termine, StatutRendezVous::Restitue], true);
        $users = $this->rendezVous->assignableUsers([$site->id]);
        $modele = $this->modeleFor($site->id, $vehicule);
        $creation = $day->sub(new DateInterval('P' . (3 + $i % 4) . 'D'))->setTime(9 + $i % 8, 15);

        $data = [
            'type' => $type,
            'prenom' => $prenom,
            'nom' => $nom,
            'telephone' => sprintf('+22507%08d', 10_203_040 + $i * 1_117),
            'email' => $i % 3 === 0 ? null : $this->email($prenom, $nom),
            'vehicule' => $vehicule,
            'modele' => $modele,
            'immatriculation' => $immatriculation,
            'kilometrage' => $km,
            'annee' => $annee,
            'dateSouhaitee' => $day->format('Y-m-d'),
            'heureSouhaitee' => $i % 4 === 3 ? null : $heure,
            'debutConfirme' => $confirme ? $day->format('Y-m-d') . ' ' . $heure . ':00' : null,
            'dureeMinutes' => $confirme ? $type->dureeEstimee() : null,
            'agence' => self::AGENCES[$i % count(self::AGENCES)],
            'description' => sprintf(self::DESCRIPTIONS[$typeValue], intdiv($km, 10_000) * 10),
            'assigne' => $confirme && $users !== [] ? $users[$i % count($users)]['id'] : null,
            'compteRendu' => $termine ? self::COMPTES_RENDUS[$typeValue] : null,
            'montantFacture' => $termine ? self::MONTANTS[$typeValue] : null,
        ];

        $id = $this->rendezVous->create($site->id, $data, $statut, null, $creation->format('Y-m-d H:i:s'), null);
        $this->rendezVous->addEvent($id, null, 'CREATION', ['source' => 'SITE', 'site' => $site->code, 'statut' => 'DEMANDE'], $creation->format('Y-m-d H:i:s'));

        // Historique plausible : chaque étape franchie jusqu'au statut final.
        $path = match ($statut) {
            StatutRendezVous::Demande => [],
            StatutRendezVous::Annule => ['ANNULE'],
            StatutRendezVous::Absent => ['CONFIRME', 'ABSENT'],
            StatutRendezVous::Confirme => ['CONFIRME'],
            StatutRendezVous::EnAtelier => ['CONFIRME', 'EN_ATELIER'],
            StatutRendezVous::Termine => ['CONFIRME', 'EN_ATELIER', 'TERMINE'],
            StatutRendezVous::Restitue => ['CONFIRME', 'EN_ATELIER', 'TERMINE', 'RESTITUE'],
        };
        $previous = 'DEMANDE';

        foreach ($path as $step => $vers) {
            $at = $vers === 'CONFIRME' || $vers === 'ANNULE'
                ? $creation->add(new DateInterval('PT' . (2 + $step) . 'H'))
                : $day->setTime((int) substr($heure, 0, 2), 0)->add(new DateInterval('PT' . (2 * $step - 1) . 'H'));
            $this->rendezVous->addEvent($id, null, 'STATUT', ['de' => $previous, 'vers' => $vers, 'note' => null], $at->format('Y-m-d H:i:s'));
            $previous = $vers;
        }
    }

    private function modeleFor(string $siteId, string $vehicule): ?string
    {
        foreach ($this->rendezVous->selectableModeles([$siteId]) as $modele) {
            if (str_ends_with(mb_strtolower($vehicule), mb_strtolower($modele['nom']))) {
                return $modele['id'];
            }
        }

        return null;
    }

    private function email(string $prenom, string $nom): string
    {
        $ascii = strtr(mb_strtolower($prenom . '.' . $nom), ['é' => 'e', 'è' => 'e', 'ï' => 'i', 'ô' => 'o', "'" => '', ' ' => '']);

        return $ascii . '@example.ci';
    }

    /**
     * @return list<Site>
     */
    private function demoSites(): array
    {
        $all = array_values(array_filter($this->sites->all(), static fn(Site $site): bool => !str_ends_with($site->code, '-test')));
        $preferred = array_values(array_filter($all, static fn(Site $site): bool => in_array($site->code, ['kia', 'greatwall'], true)));
        usort($preferred, static fn(Site $a, Site $b): int => $a->code === 'kia' ? -1 : ($b->code === 'kia' ? 1 : 0));

        return $preferred !== [] ? $preferred : $all;
    }
}
