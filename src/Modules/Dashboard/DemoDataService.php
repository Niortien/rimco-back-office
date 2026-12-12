<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Sites\Site;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\TypeLead;
use App\Shared\Uuid;
use DateInterval;
use DateTimeImmutable;

/**
 * Données de démonstration pour juger le rendu du tableau de bord. Réservées à l'environnement local.
 */
final class DemoDataService
{
    private const int LEAD_COUNT = 60;

    private const array PRENOMS = [
        'Kouamé', 'Aya', 'Yao', 'Adjoua', 'Koffi', 'Aminata', 'Fatou', 'Ibrahim', 'Mariam', 'Seydou', 'Awa', 'Konan',
        'Affoué', 'Moussa', 'Nadège', 'Serge', 'Christelle', 'Franck', 'Brice', 'Estelle', 'Ousmane', 'Salimata',
        'Yves', 'Armand', 'Josiane', 'Mamadou', 'Rokia', 'Hervé',
    ];

    private const array NOMS = [
        'Konan', 'Koné', 'Traoré', 'Kouassi', 'Yao', 'Bamba', "N'Guessan", 'Diallo', 'Coulibaly', 'Ouattara', 'Touré',
        'Koffi', 'Assi', 'Kouadio', 'Soro', 'Gnagne', 'Diabaté', 'Aka', 'Zadi', 'Tano', 'Boni', 'Séka',
    ];

    private const array AGENCES = [
        'Cocody – Riviera', 'Marcory – Zone 4', 'Plateau', 'Yopougon – Siporex', 'Treichville', 'Bouaké', 'San-Pédro', 'Abidjan – Vridi',
    ];

    private const array MODELES_KIA = ['Sportage', 'Picanto', 'Sorento', 'Seltos', 'Rio', 'K5', 'Carnival'];
    private const array MODELES_GREAT_WALL = ['Haval H6', 'Haval Jolion', 'Poer', 'Wingle 7', 'Tank 300'];
    private const array MODELES_AUTRES = ['Sportage', 'Haval H6', 'Picanto', 'Poer'];

    public function __construct(
        private readonly DemoDataRepository $repository,
        private readonly SiteRepository $sites,
        private readonly Database $db,
    ) {}

    /**
     * Crée une soixantaine de demandes sur les 21 derniers jours, dont plusieurs à date souhaitée dans la semaine
     * courante et la suivante. Refusé hors de l'environnement `local`.
     *
     * @return int nombre de demandes créées
     */
    public function seed(string $environment, ?DateTimeImmutable $now = null): int
    {
        if ($environment !== 'local') {
            throw new HttpException(403, "demo:seed est réservé à l'environnement local (APP_ENV=local).", 'FORBIDDEN');
        }

        $sites = $this->sites->all();

        if ($sites === []) {
            throw new HttpException(409, "Aucun site : créer d'abord un site (site:create).", 'NO_SITE');
        }

        $now ??= new DateTimeImmutable('now');
        $monday = $now->setTime(0, 0)->sub(new DateInterval('P' . ((int) $now->format('N') - 1) . 'D'));
        $created = 0;

        $this->db->transaction(function () use ($sites, $now, $monday, &$created): void {
            for ($i = 0; $i < self::LEAD_COUNT; ++$i) {
                $site = $sites[$i % count($sites)];
                $type = $this->pickType();
                $ageHours = $this->pickAgeHours($i);
                $createdAt = $now
                    ->sub(new DateInterval('PT' . $ageHours . 'H'))
                    ->sub(new DateInterval('PT' . random_int(0, 59) . 'M'));
                $prenom = self::PRENOMS[array_rand(self::PRENOMS)];
                $nom = self::NOMS[array_rand(self::NOMS)];
                $modele = $this->pickModele($site);
                $handle = preg_replace('/[^a-z.]/', '', mb_strtolower($this->ascii($prenom . '.' . $nom)));

                $this->repository->insert([
                    'id' => Uuid::v7(),
                    'site_id' => $site->id,
                    'type' => $type->value,
                    'statut' => $this->pickStatut($ageHours)->value,
                    'prenom' => $prenom,
                    'nom' => $nom,
                    'telephone' => sprintf(
                        '+225 0%d %02d %02d %02d %02d',
                        random_int(1, 7),
                        random_int(0, 99),
                        random_int(0, 99),
                        random_int(0, 99),
                        random_int(0, 99),
                    ),
                    'email' => random_int(0, 2) === 0 ? null : ($handle ?? 'client') . '@example.ci',
                    'modele' => $modele,
                    'agence' => self::AGENCES[array_rand(self::AGENCES)],
                    'message' => $this->message($type, $modele),
                    'date_souhaitee' => $this->pickWishDate($type, $i, $monday),
                    'created_at' => $createdAt->format('Y-m-d H:i:s'),
                ]);
                ++$created;
            }
        });

        return $created;
    }

    /**
     * @return int nombre de demandes de démonstration supprimées
     */
    public function purge(): int
    {
        return $this->repository->purge();
    }

    private function pickType(): TypeLead
    {
        $roll = random_int(1, 100);

        return match (true) {
            $roll <= 35 => TypeLead::Devis,
            $roll <= 60 => TypeLead::Essai,
            $roll <= 78 => TypeLead::Sav,
            $roll <= 90 => TypeLead::Location,
            default => TypeLead::Contact,
        };
    }

    /**
     * Âge de la demande en heures (0 à 21 jours) : plus de demandes récentes que de demandes anciennes.
     */
    private function pickAgeHours(int $index): int
    {
        // Les 8 premières sont d'aujourd'hui ou d'hier : la carte « À traiter » a de quoi afficher.
        if ($index < 8) {
            return random_int(1, 30);
        }

        $days = (int) floor(21 * (random_int(0, 1000) / 1000) ** 1.6);

        return min(21 * 24 - 1, $days * 24 + random_int(0, 23));
    }

    private function pickStatut(int $ageHours): StatutLead
    {
        $roll = random_int(1, 100);

        if ($ageHours < 48) {
            return $roll <= 65 ? StatutLead::Nouveau : ($roll <= 85 ? StatutLead::Contacte : StatutLead::Qualifie);
        }

        return match (true) {
            $roll <= 12 => StatutLead::Nouveau,
            $roll <= 20 => StatutLead::ARappeler,
            $roll <= 35 => StatutLead::Contacte,
            $roll <= 45 => StatutLead::Qualifie,
            $roll <= 52 => StatutLead::EssaiPlanifie,
            $roll <= 58 => StatutLead::DevisEnvoye,
            $roll <= 62 => StatutLead::Negociation,
            $roll <= 80 => StatutLead::Converti,
            default => StatutLead::Perdu,
        };
    }

    private function pickModele(Site $site): string
    {
        $code = mb_strtolower($site->code);
        $list = match (true) {
            str_contains($code, 'kia') => self::MODELES_KIA,
            str_contains($code, 'great') => self::MODELES_GREAT_WALL,
            default => self::MODELES_AUTRES,
        };

        return $list[array_rand($list)];
    }

    /**
     * Date souhaitée : seulement pour les essais, rendez-vous SAV et locations ; une bonne part dans la semaine
     * courante ou la suivante (le calendrier du tableau de bord a ainsi de quoi afficher).
     */
    private function pickWishDate(TypeLead $type, int $index, DateTimeImmutable $monday): ?string
    {
        if (!in_array($type, [TypeLead::Essai, TypeLead::Sav, TypeLead::Location], true)) {
            return null;
        }

        $offset = match (true) {
            $index % 5 < 3 => random_int(0, 6),
            $index % 5 === 3 => random_int(7, 13),
            default => null,
        };

        return $offset === null ? null : $monday->add(new DateInterval('P' . $offset . 'D'))->format('Y-m-d');
    }

    private function message(TypeLead $type, string $modele): string
    {
        return match ($type) {
            TypeLead::Devis => sprintf('Bonjour, je souhaite un devis pour une %s. Merci de me rappeler.', $modele),
            TypeLead::Essai => sprintf('Je voudrais essayer la %s ce week-end si possible.', $modele),
            TypeLead::Sav => 'Révision des 10 000 km, pouvez-vous me proposer un créneau ?',
            TypeLead::Location => sprintf("Location d'une %s pour quelques jours, quelles sont les conditions ?", $modele),
            TypeLead::Contact => 'Je cherche des informations sur vos agences et vos horaires.',
            TypeLead::Rappel => 'Merci de me rappeler en fin de journée.',
            TypeLead::B2b => 'Nous cherchons trois véhicules pour notre flotte commerciale.',
        };
    }

    private function ascii(string $text): string
    {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return $converted === false ? $text : $converted;
    }
}
