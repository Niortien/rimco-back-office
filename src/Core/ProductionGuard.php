<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Refuse de démarrer en production avec une configuration dangereuse : mieux vaut un site indisponible
 * qu'un site qui affiche ses erreurs, tourne en HTTP ou se connecte à la base en « root » sans mot de passe.
 */
final class ProductionGuard
{
    /**
     * @param array<string, mixed> $app      config/app.php
     * @param array<string, mixed> $database config/database.php
     *
     * @return list<string> problèmes trouvés (vide = configuration acceptable)
     */
    public static function problems(array $app, array $database): array
    {
        if (($app['env'] ?? 'production') !== 'production') {
            return [];
        }

        $problems = [];

        if (($app['debug'] ?? false) === true) {
            $problems[] = 'APP_DEBUG doit valoir false en production (le détail des erreurs serait visible par tous).';
        }

        if (!str_starts_with((string) ($app['url'] ?? ''), 'https://')) {
            $problems[] = 'APP_URL doit commencer par https:// en production.';
        }

        if (in_array(strtolower((string) ($database['username'] ?? '')), ['', 'root'], true)) {
            $problems[] = 'DB_USERNAME ne doit pas être « root » en production : créer un utilisateur MySQL dédié aux droits limités.';
        }

        if (strlen((string) ($database['password'] ?? '')) < 16) {
            $problems[] = 'DB_PASSWORD doit faire au moins 16 caractères en production.';
        }

        if (Crypto::parseKey((string) ($app['key'] ?? '')) === null) {
            $problems[] = 'APP_KEY doit être définie en production (générer avec « php bin/console.php key:generate »).';
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $app
     * @param array<string, mixed> $database
     */
    public static function enforce(array $app, array $database): void
    {
        $problems = self::problems($app, $database);

        if ($problems !== []) {
            // Le message va dans le journal d'erreurs PHP, jamais à l'écran (display_errors est coupé en production).
            throw new RuntimeException('Configuration de production refusée : ' . implode(' ', $problems));
        }
    }
}
