<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Limite le nombre de tentatives par clé sur une fenêtre de temps (fenêtre fixe).
 * Stockage fichier avec verrou : suffisant pour un serveur. Avec plusieurs serveurs,
 * remplacer par Redis sans toucher aux appelants.
 */
final class RateLimiter
{
    public function __construct(private readonly string $directory) {}

    /**
     * @return int 0 si la tentative est autorisée, sinon le nombre de secondes à attendre
     */
    public function hit(string $key, int $maxAttempts, int $windowSeconds): int
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }

        $handle = fopen($this->directory . '/' . hash('sha256', $key) . '.json', 'c+');

        if ($handle === false) {
            return 0;
        }

        try {
            flock($handle, LOCK_EX);

            $state = json_decode((string) stream_get_contents($handle), true);
            $now = time();

            if (!is_array($state) || !isset($state['start'], $state['count']) || $now - (int) $state['start'] >= $windowSeconds) {
                $state = ['start' => $now, 'count' => 0];
            }

            if ((int) $state['count'] >= $maxAttempts) {
                return max(1, (int) $state['start'] + $windowSeconds - $now);
            }

            $state['count'] = (int) $state['count'] + 1;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($state));

            return 0;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Vérifie sans compter de tentative (ex. : avant de vérifier un mot de passe).
     *
     * @return int 0 si une tentative est encore permise, sinon le nombre de secondes à attendre
     */
    public function availableIn(string $key, int $maxAttempts, int $windowSeconds): int
    {
        $file = $this->directory . '/' . hash('sha256', $key) . '.json';
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $now = time();

        if (!is_array($state) || !isset($state['start'], $state['count']) || $now - (int) $state['start'] >= $windowSeconds) {
            return 0;
        }

        return (int) $state['count'] >= $maxAttempts ? max(1, (int) $state['start'] + $windowSeconds - $now) : 0;
    }

    public function clear(string $key): void
    {
        $file = $this->directory . '/' . hash('sha256', $key) . '.json';

        if (is_file($file)) {
            unlink($file);
        }
    }
}
