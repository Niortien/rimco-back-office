<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Leads\Lead;
use App\Shared\Enums\PhaseLead;

/**
 * Tout ce que la page « Tableau de bord » affiche, déjà calculé : le gabarit ne fait qu'afficher.
 *
 * @phpstan-type StatusRow array{statut: PhaseLead, label: string, count: int, share: int, x: float, width: float}
 * @phpstan-type DayBar array{date: string, initial: string, name: string, count: int, height: float, today: bool}
 * @phpstan-type FunnelStep array{label: string, count: int, share: int, x: float, width: float}
 * @phpstan-type SiteRow array{id: string, nom: string, total: int, statuts: list<array{label: string, count: int}>}
 * @phpstan-type CalendarDay array{date: string, name: string, number: int, today: bool, leads: list<Lead>}
 */
final readonly class DashboardData
{
    /**
     * @param list<StatusRow>   $statusRows  répartition par étape (pastilles de progression)
     * @param list<DayBar>      $week        7 derniers jours
     * @param list<FunnelStep>  $funnel      entonnoir À contacter → Converties
     * @param list<Lead>        $recentNew   demandes « Nouveau » les plus récentes
     * @param list<string>      $recentTimes heure relative de chacune (« il y a 3 h »)
     * @param list<SiteRow>     $sites       un bloc par site visible
     * @param list<CalendarDay> $calendar    semaine du calendrier
     */
    public function __construct(
        public string $firstName,
        public string $userName,
        public string $initials,
        public string $roleLabel,
        public int $siteCount,
        public int $total,
        public int $nouveau,
        public int $gagne,
        public array $statusRows,
        public int $weekTotal,
        public array $week,
        public float $conversion,
        public float $gaugeCircumference,
        public float $gaugeArc,
        public array $funnel,
        public array $recentNew,
        public array $recentTimes,
        public array $sites,
        public int $mediaCount,
        public string $weekLabel,
        public string $weekParam,
        public string $previousWeekParam,
        public string $nextWeekParam,
        public bool $isCurrentWeek,
        public array $calendar,
        public int $calendarCount,
        /** Noms des prospects affichés (rôles qui traitent les demandes) ; sinon chiffres agrégés seulement. */
        public bool $showLeadDetails = true,
    ) {}
}
