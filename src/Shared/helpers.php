<?php

declare(strict_types=1);

/*
 * Fonctions utilisées dans les gabarits (views). Elles restent purement « affichage ».
 */

if (!function_exists('e')) {
    /**
     * Échappe une valeur pour l'afficher sans risque dans du HTML (anti-XSS).
     * À utiliser pour TOUTE donnée affichée dans un gabarit.
     */
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    /**
     * URL d'un fichier de public/assets avec un paramètre de version basé sur sa date de modification :
     * le navigateur peut le garder en cache longtemps, et le recharge dès qu'il change.
     */
    function asset(string $path): string
    {
        $path = '/assets/' . ltrim($path, '/');
        $file = dirname(__DIR__, 2) . '/public' . $path;

        return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? '—' : date('d/m/Y à H:i', $timestamp);
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? '—' : date('d/m/Y', $timestamp);
    }
}

if (!function_exists('format_prix')) {
    /**
     * Prix en francs CFA : 12500000 → « 12 500 000 FCFA » ; null → « Prix sur demande ».
     */
    function format_prix(?int $value): string
    {
        return $value === null ? 'Prix sur demande' : number_format($value, 0, ',', ' ') . ' FCFA';
    }
}

if (!function_exists('query_with')) {
    /**
     * Construit une query string en conservant les filtres actuels (pour la pagination).
     *
     * @param array<string, mixed> $current
     * @param array<string, mixed> $changes
     */
    function query_with(array $current, array $changes): string
    {
        $merged = array_filter(
            [...$current, ...$changes],
            static fn(mixed $value): bool => $value !== null && $value !== '',
        );

        return $merged === [] ? '' : '?' . http_build_query($merged);
    }
}
