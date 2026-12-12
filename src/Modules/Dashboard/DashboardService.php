<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Leads\Lead;
use App\Modules\Users\User;
use App\Shared\Enums\Permission;
use App\Shared\Enums\PhaseLead;
use App\Shared\Enums\StatutLead;
use DateInterval;
use DateTimeImmutable;

/**
 * Prépare les chiffres du tableau de bord pour un utilisateur : tout est filtré par ses sites visibles.
 */
final class DashboardService
{
    /** Demandes « Nouveau » listées dans la carte « À traiter ». */
    public const int RECENT_LIMIT = 5;

    /** Largeur (unités SVG) de la rangée de pastilles de progression et de l'entonnoir. */
    public const float PILLS_WIDTH = 640.0;
    public const float FUNNEL_WIDTH = 300.0;

    /** Circonférence de la jauge (rayon 78) : voir le gabarit. */
    public const float GAUGE_CIRCUMFERENCE = 2 * M_PI * 78;

    /** Hauteur maximale d'une barre du diagramme hebdomadaire (unités SVG). */
    public const float BAR_MAX_HEIGHT = 92.0;

    public function __construct(
        private readonly DashboardRepository $repository,
        private readonly DashboardMetrics $metrics,
    ) {}

    public function build(User $user, ?string $weekParam, ?DateTimeImmutable $now = null): DashboardData
    {
        $now ??= new DateTimeImmutable('now');
        $today = $now->setTime(0, 0);
        $siteIds = $user->visibleSiteIds();

        // 1. Effectifs par site et par statut : alimentent les pastilles, les grands chiffres, la jauge, l'entonnoir et l'accordéon.
        $rows = $this->repository->countsBySiteAndStatus($siteIds);
        // Statuts détaillés regroupés en 5 étapes (PhaseLead) : les graphiques restent lisibles.
        $perStatus = array_fill_keys(array_map(static fn(PhaseLead $p): string => $p->value, PhaseLead::cases()), 0);
        $perSite = [];

        foreach ($rows as $row) {
            $perSite[$row['site_id']] ??= ['nom' => $row['site_nom'], 'counts' => $perStatus];

            $phase = $row['statut'] !== null ? StatutLead::fromAny($row['statut'])?->phase() : null;

            if ($phase !== null) {
                $perStatus[$phase->value] += $row['n'];
                $perSite[$row['site_id']]['counts'][$phase->value] += $row['n'];
            }
        }

        $total = array_sum($perStatus);
        $nouveau = $perStatus[PhaseLead::Nouveau->value];
        $gagne = $perStatus[PhaseLead::Converti->value];

        // Pastilles de progression : une par statut, largeur proportionnelle à sa part.
        $shares = $this->metrics->shares($perStatus);
        $layout = $this->metrics->pillLayout(array_values($shares), self::PILLS_WIDTH, 8.0, 64.0);
        $statusRows = [];

        foreach (PhaseLead::cases() as $index => $statut) {
            $statusRows[] = [
                'statut' => $statut,
                'label' => $statut->label(),
                'count' => $perStatus[$statut->value],
                'share' => $shares[$statut->value],
                'x' => $layout[$index]['x'],
                'width' => $layout[$index]['width'],
            ];
        }

        // Entonnoir : à contacter → en cours → essai/devis → converties (parts calculées entre ces quatre étapes).
        $funnelStatuts = [PhaseLead::Nouveau, PhaseLead::EnCours, PhaseLead::Avance, PhaseLead::Converti];
        $funnelCounts = [];

        foreach ($funnelStatuts as $statut) {
            $funnelCounts[$statut->value] = $perStatus[$statut->value];
        }

        $funnelShares = $this->metrics->shares($funnelCounts);
        $funnelLayout = $this->metrics->pillLayout(array_values($funnelShares), self::FUNNEL_WIDTH, 4.0, 40.0);
        $funnel = [];

        foreach ($funnelStatuts as $index => $statut) {
            $funnel[] = [
                'label' => $statut->label(),
                'count' => $funnelCounts[$statut->value],
                'share' => $funnelShares[$statut->value],
                'x' => $funnelLayout[$index]['x'],
                'width' => $funnelLayout[$index]['width'],
            ];
        }

        // Accordéon « Par site ».
        $sites = [];

        foreach ($perSite as $id => $site) {
            $statuts = [];

            foreach (PhaseLead::cases() as $statut) {
                $statuts[] = ['label' => $statut->label(), 'count' => $site['counts'][$statut->value]];
            }

            $sites[] = ['id' => $id, 'nom' => $site['nom'], 'total' => array_sum($site['counts']), 'statuts' => $statuts];
        }

        // 2. Demandes reçues les 7 derniers jours.
        $days = $this->metrics->lastSevenDays($today);
        $daily = $this->repository->dailyCounts($siteIds, $days[0], $today->add(new DateInterval('P1D'))->format('Y-m-d'));
        $weekCounts = $this->metrics->countsForDays($days, $daily);
        $heights = $this->metrics->barHeights($weekCounts, self::BAR_MAX_HEIGHT, 8.0);
        $week = [];

        foreach ($days as $index => $day) {
            $date = new DateTimeImmutable($day);
            $week[] = [
                'date' => $day,
                'initial' => $this->metrics->dayInitial($date),
                'name' => $this->metrics->dayName($date),
                'count' => $weekCounts[$index],
                'height' => $heights[$index],
                'today' => $index === count($days) - 1,
            ];
        }

        // 3. Demandes « Nouveau » les plus récentes.
        // Noms de prospects : un commercial ne voit que les demandes qui lui sont attribuées.
        $owner = $user->can(Permission::LeadsReadAll) ? null : $user->id;
        $recent = $this->repository->recentNew($siteIds, self::RECENT_LIMIT, $owner);
        $recentTimes = array_map(
            fn(Lead $lead): string => $this->metrics->relativeTime(new DateTimeImmutable($lead->createdAt), $now),
            $recent,
        );

        // 4. Calendrier de la semaine demandée.
        $monday = $this->metrics->weekStart($weekParam, $today);
        $currentMonday = $this->metrics->mondayOf($today);
        $weekDays = $this->metrics->weekDays($monday);
        $agenda = $this->repository->agenda($siteIds, $monday->format('Y-m-d'), $weekDays[6]->format('Y-m-d'), $owner);
        $calendar = [];

        foreach ($weekDays as $date) {
            $key = $date->format('Y-m-d');
            $calendar[] = [
                'date' => $key,
                'name' => $this->metrics->dayName($date),
                'number' => (int) $date->format('j'),
                'today' => $key === $today->format('Y-m-d'),
                'leads' => array_values(array_filter($agenda, static fn(Lead $lead): bool => $lead->dateSouhaitee === $key)),
            ];
        }

        $conversion = $this->metrics->conversionRate($gagne, $total);

        // Rôles marketing : aucune coordonnée de prospect, seulement les chiffres agrégés.
        $showLeadDetails = $user->role->canReadLeads();

        if (!$showLeadDetails) {
            $recent = [];
            $recentTimes = [];
            $calendar = array_map(static fn(array $day): array => [...$day, 'leads' => []], $calendar);
        }

        return new DashboardData(
            firstName: $this->metrics->firstName($user->nom),
            userName: $user->nom,
            initials: $this->metrics->initials($user->nom),
            roleLabel: $user->role->label(),
            siteCount: count($sites),
            total: $total,
            nouveau: $nouveau,
            gagne: $gagne,
            statusRows: $statusRows,
            weekTotal: array_sum($weekCounts),
            week: $week,
            conversion: $conversion,
            gaugeCircumference: self::GAUGE_CIRCUMFERENCE,
            gaugeArc: $this->metrics->gaugeArc($conversion, self::GAUGE_CIRCUMFERENCE),
            funnel: $funnel,
            recentNew: $recent,
            recentTimes: $recentTimes,
            sites: $sites,
            mediaCount: $this->repository->mediaCount($siteIds),
            weekLabel: $this->metrics->weekLabel($monday),
            weekParam: $monday->format('Y-m-d'),
            previousWeekParam: $this->metrics->shiftWeek($monday, -1)->format('Y-m-d'),
            nextWeekParam: $this->metrics->shiftWeek($monday, 1)->format('Y-m-d'),
            isCurrentWeek: $monday->format('Y-m-d') === $currentMonday->format('Y-m-d'),
            calendar: $calendar,
            calendarCount: $showLeadDetails ? count($agenda) : 0,
            showLeadDetails: $showLeadDetails,
        );
    }
}
