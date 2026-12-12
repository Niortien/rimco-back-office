<?php

declare(strict_types=1);

namespace App\Modules\Entretien;

use DateInterval;
use DateTimeImmutable;

/**
 * Planning d'atelier de la semaine : classe pure, sans base ni horloge (testée dans tests/Unit/Entretien).
 *
 * L'atelier ouvre du lundi au samedi : six colonnes. Le dimanche n'apparaît que s'il porte un rendez-vous
 * (date souhaitée par un client sur le site, par exemple) : rien n'est jamais caché.
 */
final class EntretienPlanning
{
    private const array JOURS = [1 => 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    /**
     * @param list<RendezVous> $rendezVous rendez-vous de la semaine (dans n'importe quel ordre)
     *
     * @return list<array{date: string, name: string, number: int, today: bool, items: list<array{rdv: RendezVous, heure: ?string, fin: ?string, confirme: bool}>}>
     */
    public function days(DateTimeImmutable $monday, array $rendezVous, DateTimeImmutable $today): array
    {
        $byDay = [];

        foreach ($rendezVous as $rdv) {
            $jour = $rdv->jour();

            if ($jour !== null) {
                $byDay[$jour][] = [
                    'rdv' => $rdv,
                    'heure' => $rdv->heure(),
                    'fin' => $rdv->debutConfirme !== null ? $this->fin($rdv->debutConfirme, $rdv->dureeMinutes) : null,
                    'confirme' => $rdv->debutConfirme !== null,
                ];
            }
        }

        $days = [];
        $todayKey = $today->format('Y-m-d');

        for ($offset = 0; $offset < 7; ++$offset) {
            $date = $monday->setTime(0, 0)->add(new DateInterval('P' . $offset . 'D'));
            $key = $date->format('Y-m-d');
            $items = $byDay[$key] ?? [];

            // Dimanche : seulement s'il y a quelque chose à montrer.
            if ($offset === 6 && $items === []) {
                break;
            }

            // Par heure (sans heure en dernier), puis par nom : ordre stable d'un affichage à l'autre.
            usort($items, static fn(array $a, array $b): int => [$a['heure'] ?? '99:99', $a['rdv']->nom, $a['rdv']->id]
                <=> [$b['heure'] ?? '99:99', $b['rdv']->nom, $b['rdv']->id]);

            $days[] = [
                'date' => $key,
                'name' => self::JOURS[(int) $date->format('N')],
                'number' => (int) $date->format('j'),
                'today' => $key === $todayKey,
                'items' => $items,
            ];
        }

        return $days;
    }

    /**
     * Heure de fin (HH:MM) d'un créneau ; null sans durée. « 2026-11-16 16:30:00 » + 120 → « 18:30 ».
     */
    public function fin(string $debut, ?int $dureeMinutes): ?string
    {
        if ($dureeMinutes === null || $dureeMinutes <= 0) {
            return null;
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $debut);

        return $start === false ? null : $start->add(new DateInterval('PT' . $dureeMinutes . 'M'))->format('H:i');
    }

    /**
     * 45 → « 45 min », 90 → « 1 h 30 », 480 → « 8 h ».
     */
    public function dureeLabel(?int $minutes): string
    {
        if ($minutes === null || $minutes <= 0) {
            return '';
        }

        $heures = intdiv($minutes, 60);
        $reste = $minutes % 60;

        return match (true) {
            $heures === 0 => $reste . ' min',
            $reste === 0 => $heures . ' h',
            default => sprintf('%d h %02d', $heures, $reste),
        };
    }
}
