<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use DateInterval;
use DateTimeImmutable;

/**
 * Calculs du tableau de bord : classe pure, sans accès à la base de données ni à l'horloge.
 * Tout ce qui est « un pourcentage, une longueur d'arc, une date de semaine » vit ici pour être testé seul.
 */
final class DashboardMetrics
{
    private const array MOIS = [
        1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
    ];

    private const array MOIS_COURTS = [
        1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin',
        'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.',
    ];

    /** Jours de la semaine, du lundi (1) au dimanche (7). */
    private const array JOURS = [1 => 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    /** Au-delà de cet écart (en jours) la navigation par semaine est refusée : retour à la semaine courante. */
    private const int MAX_WEEK_OFFSET_DAYS = 800;

    /**
     * Parts en pourcentage entiers dont la somme fait toujours 100 (méthode du plus fort reste).
     * Sans aucune donnée, toutes les parts valent 0.
     *
     * @param array<string, int> $counts effectif par clé
     *
     * @return array<string, int>
     */
    public function shares(array $counts): array
    {
        $total = array_sum($counts);

        if ($total <= 0) {
            return array_map(static fn(int $count): int => 0, $counts);
        }

        $floors = [];
        $remainders = [];

        foreach ($counts as $key => $count) {
            $exact = max(0, $count) * 100 / $total;
            $floors[$key] = (int) floor($exact);
            $remainders[$key] = $exact - $floors[$key];
        }

        $missing = 100 - array_sum($floors);
        $keys = array_keys($remainders);

        // Tri stable (PHP 8) : à reste égal, l'ordre d'origine est conservé.
        usort($keys, static fn(string|int $a, string|int $b): int => $remainders[$b] <=> $remainders[$a]);

        foreach (array_slice($keys, 0, $missing) as $key) {
            ++$floors[$key];
        }

        return $floors;
    }

    /**
     * Taux de conversion : demandes gagnées ÷ total des demandes, en pourcentage (une décimale).
     */
    public function conversionRate(int $won, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round(min(max($won, 0), $total) * 100 / $total, 1);
    }

    /**
     * Longueur de l'arc d'une jauge circulaire pour un pourcentage donné.
     */
    public function gaugeArc(float $percent, float $circumference): float
    {
        return round($circumference * min(max($percent, 0.0), 100.0) / 100, 2);
    }

    /**
     * Les 7 derniers jours, du plus ancien à aujourd'hui (format AAAA-MM-JJ).
     *
     * @return list<string>
     */
    public function lastSevenDays(DateTimeImmutable $today): array
    {
        $days = [];

        for ($offset = 6; $offset >= 0; --$offset) {
            $days[] = $today->sub(new DateInterval('P' . $offset . 'D'))->format('Y-m-d');
        }

        return $days;
    }

    /**
     * Effectif de chaque jour demandé (0 quand la base n'a rien renvoyé pour ce jour).
     *
     * @param list<string>       $days
     * @param array<string, int> $countsByDay
     *
     * @return list<int>
     */
    public function countsForDays(array $days, array $countsByDay): array
    {
        return array_map(static fn(string $day): int => $countsByDay[$day] ?? 0, $days);
    }

    /**
     * Hauteur de chaque barre, proportionnelle au plus grand effectif ; un jour à 0 n'a pas de barre.
     *
     * @param list<int> $counts
     *
     * @return list<float>
     */
    public function barHeights(array $counts, float $maxHeight, float $minHeight = 0.0): array
    {
        $peak = $counts === [] ? 0 : max($counts);

        return array_map(
            static fn(int $count): float => $peak <= 0 || $count <= 0
                ? 0.0
                : round(max($minHeight, $maxHeight * $count / $peak), 2),
            $counts,
        );
    }

    /**
     * Pastilles côte à côte dont la largeur suit la part de chacune (avec une largeur minimale pour rester lisibles).
     * La somme des largeurs et des espaces vaut exactement $totalWidth.
     *
     * @param list<int> $shares
     *
     * @return list<array{x: float, width: float}>
     */
    public function pillLayout(array $shares, float $totalWidth, float $gap, float $minWidth): array
    {
        $count = count($shares);

        if ($count === 0) {
            return [];
        }

        $free = max(0.0, $totalWidth - $gap * ($count - 1) - $minWidth * $count);
        $sum = array_sum($shares);
        $layout = [];
        $x = 0.0;

        foreach ($shares as $share) {
            $part = $sum > 0 ? $share / $sum : 1 / $count;
            $width = round($minWidth + $free * $part, 2);
            $layout[] = ['x' => round($x, 2), 'width' => $width];
            $x += $width + $gap;
        }

        return $layout;
    }

    /**
     * Lundi de la semaine demandée. Une valeur absente, mal formée, impossible (30 février) ou trop éloignée
     * donne la semaine courante ; une date valide qui n'est pas un lundi est ramenée au lundi de sa semaine.
     */
    public function weekStart(?string $param, DateTimeImmutable $today): DateTimeImmutable
    {
        $current = $this->mondayOf($today);

        if ($param === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $param) !== 1) {
            return $current;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $param, $today->getTimezone());

        if ($date === false || $date->format('Y-m-d') !== $param) {
            return $current;
        }

        $monday = $this->mondayOf($date);

        if ((int) $current->diff($monday)->format('%a') > self::MAX_WEEK_OFFSET_DAYS) {
            return $current;
        }

        return $monday;
    }

    public function mondayOf(DateTimeImmutable $date): DateTimeImmutable
    {
        $offset = (int) $date->format('N') - 1;

        return $date->setTime(0, 0)->sub(new DateInterval('P' . $offset . 'D'));
    }

    /**
     * Les 7 jours d'une semaine, du lundi au dimanche.
     *
     * @return list<DateTimeImmutable>
     */
    public function weekDays(DateTimeImmutable $monday): array
    {
        $days = [];

        for ($offset = 0; $offset < 7; ++$offset) {
            $days[] = $monday->add(new DateInterval('P' . $offset . 'D'));
        }

        return $days;
    }

    public function shiftWeek(DateTimeImmutable $monday, int $weeks): DateTimeImmutable
    {
        $interval = new DateInterval('P' . abs($weeks * 7) . 'D');

        return $weeks < 0 ? $monday->sub($interval) : $monday->add($interval);
    }

    /**
     * « 9 – 15 novembre 2026 », ou « 26 oct. – 1 nov. 2026 » pour une semaine à cheval sur deux mois.
     */
    public function weekLabel(DateTimeImmutable $monday): string
    {
        $sunday = $monday->add(new DateInterval('P6D'));
        $year = (int) $sunday->format('Y');

        if ($monday->format('Y-m') === $sunday->format('Y-m')) {
            return sprintf('%d – %d %s %d', (int) $monday->format('j'), (int) $sunday->format('j'), self::MOIS[(int) $sunday->format('n')], $year);
        }

        $startYear = (int) $monday->format('Y');

        return sprintf(
            '%d %s%s – %d %s %d',
            (int) $monday->format('j'),
            self::MOIS_COURTS[(int) $monday->format('n')],
            $startYear === $year ? '' : ' ' . $startYear,
            (int) $sunday->format('j'),
            self::MOIS_COURTS[(int) $sunday->format('n')],
            $year,
        );
    }

    /**
     * Libellé court d'un jour de la semaine (« Lun »…« Dim »).
     */
    public function dayName(DateTimeImmutable $date): string
    {
        return self::JOURS[(int) $date->format('N')];
    }

    /**
     * Initiale d'un jour de la semaine (L M M J V S D), pour les diagrammes.
     */
    public function dayInitial(DateTimeImmutable $date): string
    {
        return mb_substr($this->dayName($date), 0, 1);
    }

    /**
     * Heure relative d'une demande : « à l'instant », « il y a 12 min », « il y a 3 h », « hier », « il y a 4 j ».
     */
    public function relativeTime(DateTimeImmutable $then, DateTimeImmutable $now): string
    {
        $seconds = max(0, $now->getTimestamp() - $then->getTimestamp());

        return match (true) {
            $seconds < 60 => "à l'instant",
            $seconds < 3600 => sprintf('il y a %d min', intdiv($seconds, 60)),
            $seconds < 86400 => sprintf('il y a %d h', intdiv($seconds, 3600)),
            $seconds < 172800 => 'hier',
            default => sprintf('il y a %d j', intdiv($seconds, 86400)),
        };
    }

    /**
     * Prénom affiché dans l'accueil : le premier mot du nom.
     */
    public function firstName(string $fullName): string
    {
        $parts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false || $parts === [] ? '' : $parts[0];
    }

    /**
     * Initiales (deux au plus) d'un nom, en majuscules.
     */
    public function initials(string $fullName): string
    {
        $parts = preg_split('/\s+/u', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);

        if ($parts === false || $parts === []) {
            return '?';
        }

        $letters = array_map(
            static fn(string $part): string => mb_strtoupper(mb_substr($part, 0, 1)),
            array_slice($parts, 0, 2),
        );

        return implode('', $letters);
    }
}
