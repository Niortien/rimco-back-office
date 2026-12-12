<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\DatabaseBackup;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Migrator;
use App\Core\RateLimiter;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Middleware\HttpsMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Modules\ApiDocs\ApiDocsController;
use App\Modules\Media\ImageProcessor;
use App\Modules\Media\MediaRepository;
use App\Modules\Media\MediaService;

/*
 * Fabriques des classes qui ont besoin de configuration.
 * Toutes les autres (contrôleurs, services, repositories…) sont construites automatiquement
 * à partir des types de leur constructeur : inutile de les déclarer ici.
 */
return [
    Database::class => static fn(Application $app): Database => new Database([
        'host' => (string) $app->config('database.host'),
        'port' => (int) $app->config('database.port'),
        'database' => (string) $app->config('database.database'),
        'username' => (string) $app->config('database.username'),
        'password' => (string) $app->config('database.password'),
    ]),

    Crypto::class => static fn(Application $app): Crypto => new Crypto((string) $app->config('app.key')),

    View::class => static fn(Application $app): View => new View($app->basePath),

    ApiDocsController::class => static fn(Application $app): ApiDocsController => new ApiDocsController(
        $app->get(View::class),
        $app->path('docs/openapi.json'),
    ),

    SecurityHeadersMiddleware::class => static fn(Application $app): SecurityHeadersMiddleware => new SecurityHeadersMiddleware(
        (string) $app->config('app.media.url'),
    ),

    HttpsMiddleware::class => static fn(Application $app): HttpsMiddleware => new HttpsMiddleware(
        (bool) $app->config('app.force_https'),
        (string) $app->config('app.url'),
    ),

    Session::class => static fn(Application $app): Session => new Session(
        (string) $app->config('app.session.name'),
        (int) $app->config('app.session.idle_timeout'),
        (int) $app->config('app.session.max_lifetime'),
    ),

    Logger::class => static fn(Application $app): Logger => new Logger($app->path('storage/logs')),

    RateLimiter::class => static fn(Application $app): RateLimiter => new RateLimiter($app->path('storage/cache/ratelimit')),

    RateLimitMiddleware::class => static fn(Application $app): RateLimitMiddleware => new RateLimitMiddleware(
        $app->get(RateLimiter::class),
        (array) $app->config('app.rate_limits'),
    ),

    DatabaseBackup::class => static fn(Application $app): DatabaseBackup => new DatabaseBackup(
        [
            'host' => (string) $app->config('database.host'),
            'port' => (int) $app->config('database.port'),
            'database' => (string) $app->config('database.database'),
            'username' => (string) $app->config('database.username'),
            'password' => (string) $app->config('database.password'),
        ],
        // Chemin absolu (/var/backups/rimco, D:/sauvegardes) tel quel ; chemin relatif depuis la racine du projet.
        preg_match('#^([A-Za-z]:)?[/\\\\]#', $dir = (string) (Env::get('BACKUP_DIR') ?? 'storage/backups')) === 1 ? $dir : $app->path($dir),
        (string) Env::get('BACKUP_PASSPHRASE', ''),
        (string) Env::get('MYSQLDUMP_PATH', 'mysqldump'),
        (string) Env::get('MYSQL_PATH', 'mysql'),
        $app->config('app.env') === 'production',
    ),

    Migrator::class => static fn(Application $app): Migrator => new Migrator(
        $app->get(Database::class),
        $app->path('database/migrations'),
    ),

    ImageProcessor::class => static fn(Application $app): ImageProcessor => new ImageProcessor(
        $app->path('public/media'),
        (string) $app->config('app.media.url'),
        array_values(array_map('intval', (array) $app->config('app.media.widths'))),
        (int) $app->config('app.media.quality'),
        (int) $app->config('app.media.max_pixels'),
    ),

    MediaService::class => static fn(Application $app): MediaService => new MediaService(
        $app->get(MediaRepository::class),
        $app->get(ImageProcessor::class),
        $app->get(Validator::class),
        (int) $app->config('app.media.max_bytes'),
    ),
];
