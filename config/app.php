<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'name' => Env::get('APP_NAME', 'RIMCO Back-office'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim((string) Env::get('APP_URL', 'http://127.0.0.1:8080'), '/'),
    'timezone' => Env::get('APP_TIMEZONE', 'Africa/Abidjan'),
    // Clé de chiffrement des secrets stockés en base (secret MFA, paramètres d'intégration) : « base64: » + 32 octets.
    'key' => (string) Env::get('APP_KEY', ''),
    // Redirige HTTP vers HTTPS (et refuse les écritures en clair). Activé par défaut hors environnement « local ».
    'force_https' => Env::bool('FORCE_HTTPS', Env::get('APP_ENV', 'production') !== 'local'),

    'session' => [
        'name' => 'rimco_bo',
        'idle_timeout' => Env::int('SESSION_IDLE_TIMEOUT', 3600),
        // Durée maximale d'une session, même active (secondes) : il faut se reconnecter au moins une fois par jour de travail.
        'max_lifetime' => Env::int('SESSION_MAX_LIFETIME', 43200),
    ],

    // [nombre maximum de requêtes, fenêtre en secondes, portée « client » (défaut) ou « site »]
    'rate_limits' => [
        // Formulaires des sites : par visiteur (adresse transmise par le site, voir RateLimitMiddleware)…
        'api_leads' => [5, 600],
        // … et plafond global par site, pour qu'un robot aux adresses multiples ne remplisse pas la base.
        'api_leads_site' => [300, 3600, 'site'],
        // Formulaire « Prendre rendez-vous » de l'atelier : mêmes plafonds, compteurs séparés.
        'api_rendez_vous' => [5, 600],
        'api_rendez_vous_site' => [300, 3600, 'site'],
        // Plafond large par adresse IP (toutes tentatives) contre ceux qui essaient beaucoup de comptes.
        // Les échecs par compte (5 / 15 min) sont limités dans AuthController.
        'login' => [30, 900],
    ],

    'media' => [
        'url' => rtrim((string) Env::get('MEDIA_URL', '/media'), '/'),
        // Largeurs générées pour chaque image (srcset). Jamais agrandies au-delà de l'original.
        'widths' => [400, 800, 1200, 1920],
        'quality' => 80,
        'max_bytes' => 8 * 1024 * 1024,
        // Protection contre les images « bombe » (très grandes dimensions, fichier léger)
        'max_pixels' => 40_000_000,
    ],
];
