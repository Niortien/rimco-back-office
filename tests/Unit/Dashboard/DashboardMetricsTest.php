<?php

declare(strict_types=1);

namespace Tests\Unit\Dashboard;

use App\Modules\Dashboard\DashboardMetrics;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DashboardMetricsTest extends TestCase
{
    private DashboardMetrics $metrics;

    protected function setUp(): void
    {
        $this->metrics = new DashboardMetrics();
    }

    private function date(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('Africa/Abidjan'));
    }

    #[Test]
    public function sharesAlwaysAddUpToOneHundred(): void
    {
        $shares = $this->metrics->shares(['A' => 1, 'B' => 1, 'C' => 1]);

        self::assertSame(100, array_sum($shares));
        self::assertSame(['A' => 34, 'B' => 33, 'C' => 33], $shares);
    }

    #[Test]
    public function sharesAreProportional(): void
    {
        self::assertSame(['A' => 50, 'B' => 25, 'C' => 25, 'D' => 0], $this->metrics->shares(['A' => 6, 'B' => 3, 'C' => 3, 'D' => 0]));
    }

    #[Test]
    public function sharesAreAllZeroWithoutData(): void
    {
        self::assertSame(['A' => 0, 'B' => 0], $this->metrics->shares(['A' => 0, 'B' => 0]));
        self::assertSame([], $this->metrics->shares([]));
    }

    /**
     * @return iterable<string, array{int, int, float}>
     */
    public static function conversionCases(): iterable
    {
        yield 'aucune demande' => [0, 0, 0.0];
        yield 'aucune gagnée' => [0, 12, 0.0];
        yield 'un tiers' => [4, 12, 33.3];
        yield 'toutes gagnées' => [5, 5, 100.0];
        yield 'plus de gagnées que de demandes (incohérent)' => [9, 5, 100.0];
        yield 'négatif ignoré' => [-3, 5, 0.0];
    }

    #[Test]
    #[DataProvider('conversionCases')]
    public function conversionRateIsWonOverTotal(int $won, int $total, float $expected): void
    {
        self::assertSame($expected, $this->metrics->conversionRate($won, $total));
    }

    #[Test]
    public function gaugeArcIsAFractionOfTheCircumference(): void
    {
        self::assertSame(0.0, $this->metrics->gaugeArc(0, 400));
        self::assertSame(100.0, $this->metrics->gaugeArc(25, 400));
        self::assertSame(400.0, $this->metrics->gaugeArc(100, 400));
        self::assertSame(400.0, $this->metrics->gaugeArc(180, 400), 'Au-delà de 100 % l\'arc reste un tour complet.');
        self::assertSame(0.0, $this->metrics->gaugeArc(-5, 400));
    }

    #[Test]
    public function lastSevenDaysEndToday(): void
    {
        $days = $this->metrics->lastSevenDays($this->date('2026-11-08'));

        self::assertSame(['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-07', '2026-11-08'], $days);
    }

    #[Test]
    public function lastSevenDaysCrossMonthAndYearBoundaries(): void
    {
        $days = $this->metrics->lastSevenDays($this->date('2027-01-03'));

        self::assertSame('2026-12-28', $days[0]);
        self::assertSame('2027-01-03', $days[6]);
    }

    #[Test]
    public function missingDaysCountAsZero(): void
    {
        $days = ['2026-11-06', '2026-11-07', '2026-11-08'];

        self::assertSame([2, 0, 5], $this->metrics->countsForDays($days, ['2026-11-06' => 2, '2026-11-08' => 5, '2026-10-01' => 9]));
    }

    #[Test]
    public function barHeightsFollowThePeakAndKeepAMinimum(): void
    {
        self::assertSame([100.0, 50.0, 0.0, 10.0], $this->metrics->barHeights([20, 10, 0, 1], 100.0, 10.0));
        self::assertSame([0.0, 0.0], $this->metrics->barHeights([0, 0], 100.0, 10.0));
        self::assertSame([], $this->metrics->barHeights([], 100.0));
    }

    #[Test]
    public function pillsFillExactlyTheAvailableWidth(): void
    {
        $layout = $this->metrics->pillLayout([60, 25, 10, 5, 0], 640.0, 8.0, 64.0);

        $last = $layout[4];
        self::assertEqualsWithDelta(640.0, $last['x'] + $last['width'], 0.05);
        self::assertSame(0.0, $layout[0]['x']);

        foreach ($layout as $pill) {
            self::assertGreaterThanOrEqual(64.0, $pill['width']);
        }

        self::assertGreaterThan($layout[1]['width'], $layout[0]['width']);
    }

    #[Test]
    public function pillsAreEqualWithoutData(): void
    {
        $layout = $this->metrics->pillLayout([0, 0, 0, 0], 400.0, 0.0, 10.0);

        self::assertSame(100.0, $layout[0]['width']);
        self::assertSame(300.0, $layout[3]['x']);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function weekCases(): iterable
    {
        // « Aujourd'hui » vaut dimanche 8 novembre 2026 : sa semaine commence le lundi 2 novembre.
        yield 'absent' => [null, '2026-11-02'];
        yield 'vide' => ['', '2026-11-02'];
        yield 'texte' => ['bientôt', '2026-11-02'];
        yield 'mauvais format' => ['2026-1-5', '2026-11-02'];
        yield 'date impossible' => ['2026-02-30', '2026-11-02'];
        yield 'injection' => ['2026-11-09\' OR 1=1', '2026-11-02'];
        yield 'un lundi' => ['2026-11-09', '2026-11-09'];
        yield 'un mercredi ramené au lundi' => ['2026-11-11', '2026-11-09'];
        yield 'un dimanche ramené au lundi' => ['2026-11-15', '2026-11-09'];
        yield 'semaine précédente' => ['2026-10-26', '2026-10-26'];
        yield 'trop loin dans le futur' => ['2031-01-05', '2026-11-02'];
        yield 'trop loin dans le passé' => ['2020-01-06', '2026-11-02'];
    }

    #[Test]
    #[DataProvider('weekCases')]
    public function weekStartIsAlwaysAValidMonday(?string $param, string $expected): void
    {
        $monday = $this->metrics->weekStart($param, $this->date('2026-11-08 18:30'));

        self::assertSame($expected, $monday->format('Y-m-d'));
        self::assertSame('1', $monday->format('N'));
    }

    #[Test]
    public function aWeekHasSevenDaysFromMondayToSunday(): void
    {
        $days = $this->metrics->weekDays($this->date('2026-11-09'));

        self::assertCount(7, $days);
        self::assertSame('2026-11-09', $days[0]->format('Y-m-d'));
        self::assertSame('2026-11-15', $days[6]->format('Y-m-d'));
        self::assertSame('Lun', $this->metrics->dayName($days[0]));
        self::assertSame('Dim', $this->metrics->dayName($days[6]));
        self::assertSame('D', $this->metrics->dayInitial($days[6]));
    }

    #[Test]
    public function shiftingAWeekMovesBySevenDays(): void
    {
        $monday = $this->date('2026-11-02');

        self::assertSame('2026-11-09', $this->metrics->shiftWeek($monday, 1)->format('Y-m-d'));
        self::assertSame('2026-10-26', $this->metrics->shiftWeek($monday, -1)->format('Y-m-d'));
    }

    #[Test]
    public function weekLabelsAreReadableInFrench(): void
    {
        self::assertSame('9 – 15 novembre 2026', $this->metrics->weekLabel($this->date('2026-11-09')));
        self::assertSame('26 oct. – 1 nov. 2026', $this->metrics->weekLabel($this->date('2026-10-26')));
        self::assertSame('28 déc. 2026 – 3 janv. 2027', $this->metrics->weekLabel($this->date('2026-12-28')));
    }

    #[Test]
    public function relativeTimeUsesTheRightUnit(): void
    {
        $now = $this->date('2026-11-08 12:00:00');

        self::assertSame("à l'instant", $this->metrics->relativeTime($this->date('2026-11-08 11:59:30'), $now));
        self::assertSame('il y a 12 min', $this->metrics->relativeTime($this->date('2026-11-08 11:48:00'), $now));
        self::assertSame('il y a 3 h', $this->metrics->relativeTime($this->date('2026-11-08 09:00:00'), $now));
        self::assertSame('hier', $this->metrics->relativeTime($this->date('2026-11-07 09:00:00'), $now));
        self::assertSame('il y a 4 j', $this->metrics->relativeTime($this->date('2026-11-04 12:00:00'), $now));
        self::assertSame("à l'instant", $this->metrics->relativeTime($this->date('2026-11-08 13:00:00'), $now), 'Une date future ne donne jamais de durée négative.');
    }

    #[Test]
    public function firstNameIsTheFirstWord(): void
    {
        self::assertSame('Kouamé', $this->metrics->firstName('  Kouamé   Yao '));
        self::assertSame('Admin', $this->metrics->firstName('Admin'));
        self::assertSame('', $this->metrics->firstName('   '));
    }

    #[Test]
    public function initialsAreAtMostTwoUppercaseLetters(): void
    {
        self::assertSame('KY', $this->metrics->initials('Kouamé Yao'));
        self::assertSame('ÉA', $this->metrics->initials('élodie ama traoré'));
        self::assertSame('A', $this->metrics->initials('admin'));
        self::assertSame('?', $this->metrics->initials(''));
    }
}
