<?php

declare(strict_types=1);

namespace Tests\Unit\Entretien;

use App\Modules\Dashboard\DashboardMetrics;
use App\Modules\Entretien\EntretienPlanning;
use App\Modules\Entretien\RendezVous;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntretienPlanningTest extends TestCase
{
    private EntretienPlanning $planning;
    private DateTimeImmutable $monday;

    protected function setUp(): void
    {
        $this->planning = new EntretienPlanning();
        $this->monday = new DateTimeImmutable('2026-11-16 00:00:00');
    }

    #[Test]
    public function laSemaineVaDuLundiAuSamediSansDimancheVide(): void
    {
        $days = $this->planning->days($this->monday, [], new DateTimeImmutable('2026-11-18 10:00'));

        self::assertSame(['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'], array_column($days, 'name'));
        self::assertSame(['2026-11-16', '2026-11-21'], [$days[0]['date'], $days[5]['date']]);
        self::assertSame([false, false, true, false, false, false], array_column($days, 'today'));
    }

    #[Test]
    public function unRendezVousLeDimancheFaitApparaitreLeDimanche(): void
    {
        $days = $this->planning->days($this->monday, [$this->rdv('a', '2026-11-22', null, null)], $this->monday);

        self::assertCount(7, $days);
        self::assertSame('Dim', $days[6]['name']);
        self::assertCount(1, $days[6]['items']);
    }

    #[Test]
    public function leCreneauConfirmePrimeEtLesRendezVousSontTriesParHeure(): void
    {
        $items = [
            $this->rdv('sans-heure', '2026-11-17', null, null),
            // Souhaité le mardi, mais confirmé le mercredi à 08:00 : il est rangé le mercredi.
            $this->rdv('deplace', '2026-11-17', '09:00', '2026-11-18 08:00:00', 90),
            $this->rdv('tard', '2026-11-17', '15:30', null),
            $this->rdv('tot', '2026-11-17', null, '2026-11-17 08:30:00', 120),
            $this->rdv('hors-semaine', '2026-11-30', null, null),
        ];

        $days = $this->planning->days($this->monday, $items, $this->monday);
        $mardi = $days[1]['items'];

        self::assertSame(['tot', 'tard', 'sans-heure'], array_map(static fn(array $i): string => $i['rdv']->nom, $mardi));
        self::assertSame(['08:30', '10:30', true], [$mardi[0]['heure'], $mardi[0]['fin'], $mardi[0]['confirme']]);
        self::assertSame(['15:30', null, false], [$mardi[1]['heure'], $mardi[1]['fin'], $mardi[1]['confirme']]);
        self::assertNull($mardi[2]['heure']);
        self::assertSame(['deplace'], array_map(static fn(array $i): string => $i['rdv']->nom, $days[2]['items']));
        self::assertSame('09:30', $days[2]['items'][0]['fin']);
        self::assertSame(4, array_sum(array_map(static fn(array $d): int => count($d['items']), $days)));
    }

    #[Test]
    public function finEtDureeSontCalculees(): void
    {
        self::assertSame('18:30', $this->planning->fin('2026-11-16 16:30:00', 120));
        self::assertSame('00:15', $this->planning->fin('2026-11-16 23:45:00', 30));
        self::assertNull($this->planning->fin('2026-11-16 16:30:00', null));
        self::assertSame('45 min', $this->planning->dureeLabel(45));
        self::assertSame('1 h 30', $this->planning->dureeLabel(90));
        self::assertSame('8 h', $this->planning->dureeLabel(480));
        self::assertSame('', $this->planning->dureeLabel(null));
    }

    #[Test]
    public function laSemaineDemandeeEstValideeCommeAuTableauDeBord(): void
    {
        $metrics = new DashboardMetrics();
        $today = new DateTimeImmutable('2026-11-18 10:00');

        self::assertSame('2026-11-16', $metrics->weekStart(null, $today)->format('Y-m-d'));
        self::assertSame('2026-11-23', $metrics->weekStart('2026-11-26', $today)->format('Y-m-d'));
        self::assertSame('2026-11-16', $metrics->weekStart('2026-02-30', $today)->format('Y-m-d'));
        self::assertSame('2026-11-16', $metrics->weekStart("2026-11-23' OR 1=1", $today)->format('Y-m-d'));
    }

    private function rdv(string $nom, ?string $dateSouhaitee, ?string $heureSouhaitee, ?string $debutConfirme, ?int $duree = null): RendezVous
    {
        return RendezVous::fromRow([
            'id' => 'id-' . $nom,
            'site_id' => 'site',
            'site_nom' => 'Site',
            'statut' => $debutConfirme === null ? 'DEMANDE' : 'CONFIRME',
            'type_intervention' => 'REVISION',
            'prenom' => 'Test',
            'nom' => $nom,
            'telephone' => '0700000000',
            'date_souhaitee' => $dateSouhaitee,
            'heure_souhaitee' => $heureSouhaitee,
            'debut_confirme' => $debutConfirme,
            'duree_minutes' => $duree,
            'consentement_at' => '2026-11-01 00:00:00',
            'created_at' => '2026-11-01 00:00:00',
            'updated_at' => '2026-11-01 00:00:00',
        ]);
    }
}
