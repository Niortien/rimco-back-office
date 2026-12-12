<?php

declare(strict_types=1);

/*
 * Commandes d'administration (à lancer depuis la racine du projet) :
 *
 *   php bin/console.php migrate
 *   php bin/console.php migrate:rollback
 *       → annule la dernière migration avec son fichier .down.sql ; en production, ajouter --confirmer
 *   php bin/console.php key:generate
 *       → affiche une nouvelle APP_KEY à copier dans .env (n'écrit rien)
 *   php bin/console.php site:create <code> <nom> <domaine>
 *   php bin/console.php site:rotate-key <code>
 *   php bin/console.php user:create <email> <nom> <SUPER_ADMIN|DIRECTION_MARKETING|MARKETEER|COMMERCIAL> [code-site,code-site]
 *       → le mot de passe est demandé ensuite (ou lu depuis l'entrée standard)
 *   php bin/console.php user:password <email>
 *       → change le mot de passe d'un compte (demandé ensuite)
 *   php bin/console.php demo:seed
 *       → crée une soixantaine de demandes de démonstration (utm_source = 'demo') ; refusé si APP_ENV n'est pas « local »
 *   php bin/console.php demo:purge
 *       → supprime uniquement les demandes de démonstration
 *   php bin/console.php catalogue:seed
 *       → crée le catalogue de démonstration (Kia, Haval, Great Wall), idempotent ; refusé si APP_ENV n'est pas « local »
 *   php bin/console.php contenu:seed
 *       → crée pages et articles de démonstration pour chaque site (sauf « *-test »), idempotent ; refusé si APP_ENV n'est pas « local »
 *   php bin/console.php entretien:seed
 *       → crée 25 rendez-vous d'atelier de démonstration (kia, greatwall) sur 3 semaines, idempotent ; refusé si APP_ENV n'est pas « local »
 *   php bin/console.php db:backup
 *       → sauvegarde la base (gzip, chiffrée si BACKUP_PASSPHRASE) dans storage/backups, puis applique la rotation ; à lancer par cron
 *   php bin/console.php db:restore <fichier> <base-cible>
 *       → restaure une sauvegarde dans une AUTRE base (vérification) ; la base principale est refusée sauf avec --ecraser-base-principale
 *   php bin/console.php db:test-setup
 *       → crée et migre la base de test (DB_TEST_DATABASE, ou <DB_DATABASE>_test)
 */

use App\Core\Application;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\DatabaseBackup;
use App\Core\Env;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Migrator;
use App\Modules\Catalogue\CatalogueDemoService;
use App\Modules\Contenu\ContenuDemoService;
use App\Modules\Dashboard\DemoDataService;
use App\Modules\Entretien\EntretienDemoService;
use App\Modules\Sites\SiteService;
use App\Modules\Users\AuthService;
use App\Modules\Users\UserSchema;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$app = Application::boot(dirname(__DIR__));
$argv = array_values(array_map('strval', is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : []));
$command = $argv[1] ?? 'help';
$args = array_slice($argv, 2);

$out = static function (string $message): void {
    fwrite(STDOUT, $message . PHP_EOL);
};

try {
    switch ($command) {
        case 'migrate':
            $done = $app->get(Migrator::class)->migrate();
            $out($done === [] ? 'Base déjà à jour.' : 'Migrations appliquées : ' . implode(', ', $done));
            break;

        case 'migrate:rollback':
            if ($app->config('app.env') === 'production' && !in_array('--confirmer', $args, true)) {
                throw new RuntimeException('Refusé en production sans --confirmer : faire d\'abord une sauvegarde (db:backup).');
            }

            $undone = $app->get(Migrator::class)->rollback();
            $out($undone === null ? 'Aucune migration à annuler.' : 'Migration annulée : ' . $undone);
            break;

        case 'key:generate':
            $out('APP_KEY=' . Crypto::generateKey());
            $out('Copier cette ligne dans .env. Ne jamais la changer ensuite : les secrets déjà chiffrés deviendraient illisibles.');
            break;

        case 'db:backup':
            $backup = $app->get(DatabaseBackup::class);
            $file = $backup->backup();
            $out(sprintf('Sauvegarde créée : %s (%d Ko).', $file, (int) ceil(filesize($file) / 1024)));
            $deleted = $backup->rotate();
            $out($deleted === [] ? 'Rotation : rien à supprimer.' : 'Rotation : ' . count($deleted) . ' ancienne(s) sauvegarde(s) supprimée(s).');
            break;

        case 'db:restore':
            [$file, $target] = array_pad($args, 2, '');
            $main = (string) $app->config('database.database');

            if ($target === $main && !in_array('--ecraser-base-principale', $args, true)) {
                throw new RuntimeException(sprintf(
                    'Refusé : « %s » est la base principale. Restaurer dans une base de contrôle (ex. %s_restauration), '
                    . 'ou ajouter --ecraser-base-principale en cas de vraie reprise après incident.',
                    $main,
                    $main,
                ));
            }

            $tables = $app->get(DatabaseBackup::class)->restore($file, $target);
            $out(sprintf('Restauration terminée dans « %s » : %d table(s).', $target, $tables));
            break;

        case 'db:test-setup':
            // Lancée sans le bootstrap des tests : on calcule ici la même base de test que tests/bootstrap.php.
            $main = (string) $app->config('database.database');
            $test = (string) (Env::get('DB_TEST_DATABASE') ?? $main . '_test');

            if ($test === $main || preg_match('/^[A-Za-z0-9_]{1,64}$/', $test) !== 1) {
                throw new RuntimeException('DB_TEST_DATABASE doit être un nom valide et différent de DB_DATABASE.');
            }

            if ($app->config('app.env') === 'production') {
                throw new RuntimeException('Refusé en production : la base de test se crée sur un poste de développement.');
            }

            $config = [
                'host' => (string) $app->config('database.host'),
                'port' => (int) $app->config('database.port'),
                'database' => $test,
                'username' => (string) $app->config('database.username'),
                'password' => (string) $app->config('database.password'),
            ];
            $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $config['host'], $config['port']), $config['username'], $config['password']);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . $test . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

            $done = (new Migrator(new Database($config), $app->path('database/migrations')))->migrate();
            $out(sprintf('Base de test « %s » prête (%d migration(s) appliquée(s)).', $test, count($done)));
            break;

        case 'site:create':
            [$code, $nom, $domaine] = array_pad($args, 3, '');
            $result = $app->get(SiteService::class)->create(['code' => $code, 'nom' => $nom, 'domaine' => $domaine]);
            $out(sprintf('Site « %s » créé (id %s).', $result['site']->nom, $result['site']->id));
            $out('Clé API (affichée UNE seule fois, à mettre dans le .env du site) :');
            $out($result['apiKey']);
            break;

        case 'site:rotate-key':
            $key = $app->get(SiteService::class)->rotateKey($args[0] ?? '');
            $out('Nouvelle clé API (l\'ancienne ne fonctionne plus) :');
            $out($key);
            break;

        case 'user:create':
            [$email, $nom, $role, $sites] = array_pad($args, 4, '');
            fwrite(STDOUT, sprintf('Mot de passe (%d caractères minimum) : ', UserSchema::PASSWORD_MIN));
            // PowerShell (Windows) ajoute un BOM UTF-8 invisible à ce qu'il transmet par « | » : on le retire.
            $password = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets(STDIN)) ?? '');
            $siteCodes = array_values(array_filter(array_map('trim', explode(',', $sites))));

            $id = $app->get(AuthService::class)->createUser(
                ['email' => $email, 'nom' => $nom, 'role' => strtoupper($role), 'password' => $password],
                $siteCodes,
            );
            $out(PHP_EOL . sprintf('Utilisateur créé (id %s).', $id));
            break;

        case 'user:password':
            $email = $args[0] ?? '';
            fwrite(STDOUT, sprintf('Nouveau mot de passe (%d caractères minimum) : ', UserSchema::PASSWORD_MIN));
            // PowerShell (Windows) ajoute un BOM UTF-8 invisible à ce qu'il transmet par « | » : on le retire.
            $password = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets(STDIN)) ?? '');

            $app->get(AuthService::class)->changePassword(['email' => $email, 'password' => $password]);
            $out(PHP_EOL . sprintf('Mot de passe de %s mis à jour (stocké en bcrypt).', $email));
            break;

        case 'demo:seed':
            $count = $app->get(DemoDataService::class)->seed((string) $app->config('app.env'));
            $out(sprintf('%d demandes de démonstration créées (utm_source = demo). Pour les retirer : php bin/console.php demo:purge', $count));
            break;

        case 'demo:purge':
            $out(sprintf('%d demandes de démonstration supprimées.', $app->get(DemoDataService::class)->purge()));
            break;

        case 'catalogue:seed':
            $created = $app->get(CatalogueDemoService::class)->seed((string) $app->config('app.env'));
            $out(sprintf(
                'Catalogue de démonstration : %d marque(s), %d modèle(s), %d version(s) et %d liaison(s) site-marque créés.',
                $created['marques'],
                $created['modeles'],
                $created['versions'],
                $created['liaisons'],
            ));
            $out('Déjà présents (même slug) : conservés tels quels. Relancer la commande ne crée aucun doublon.');
            break;

        case 'contenu:seed':
            $created = $app->get(ContenuDemoService::class)->seed((string) $app->config('app.env'));
            $out(sprintf(
                'Contenu de démonstration : %d site(s) traité(s), %d page(s) et %d article(s) créés.',
                $created['sites'],
                $created['pages'],
                $created['articles'],
            ));
            $out('Déjà présents (même slug sur le même site) : conservés tels quels. Relancer la commande ne crée aucun doublon.');
            break;

        case 'entretien:seed':
            $created = $app->get(EntretienDemoService::class)->seed((string) $app->config('app.env'));
            $out(sprintf('Rendez-vous d\'atelier de démonstration : %d créé(s), %d déjà présent(s) (même immatriculation sur le même site, conservés tels quels).', $created['rendezVous'], $created['ignores']));
            break;

        default:
            $out('Commandes : migrate | migrate:rollback | key:generate | site:create <code> <nom> <domaine> | site:rotate-key <code> '
                . '| user:create <email> <nom> <SUPER_ADMIN|DIRECTION_MARKETING|MARKETEER|COMMERCIAL> [sites] | user:password <email> '
                . '| demo:seed | demo:purge | catalogue:seed | contenu:seed | entretien:seed '
                . '| db:backup | db:restore <fichier> <base-cible> | db:test-setup');
    }
} catch (ValidationException $exception) {
    foreach ($exception->errors as $field => $message) {
        fwrite(STDERR, sprintf('  %s : %s', $field, $message) . PHP_EOL);
    }
    exit(1);
} catch (HttpException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (RuntimeException|PDOException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
