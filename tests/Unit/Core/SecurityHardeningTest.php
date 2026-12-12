<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\DatabaseBackup;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Logger;
use App\Core\ProductionGuard;
use App\Middleware\HttpsMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Durcissement avant mise en ligne : configuration de production, HTTPS, journaux sans données personnelles,
 * rotation des sauvegardes.
 */
final class SecurityHardeningTest extends TestCase
{
    private const array SAFE_DB = ['username' => 'rimco_app', 'password' => 'une-phrase-de-passe-longue'];
    private const array SAFE_APP = ['env' => 'production', 'debug' => false, 'url' => 'https://bo.rimco-motors.com', 'key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='];

    #[Test]
    public function uneConfigurationDeProductionSaineEstAcceptee(): void
    {
        self::assertSame([], ProductionGuard::problems(self::SAFE_APP, self::SAFE_DB));
    }

    #[Test]
    public function laProductionRefuseDebugHttpRootMotDePasseFaibleEtCleAbsente(): void
    {
        $problems = ProductionGuard::problems(
            ['env' => 'production', 'debug' => true, 'url' => 'http://bo.rimco-motors.com'],
            ['username' => 'root', 'password' => ''],
        );

        self::assertCount(5, $problems);
        self::assertStringContainsString('APP_KEY', $problems[4]);
    }

    #[Test]
    public function laProductionRefuseUneAppKeyMalFormee(): void
    {
        $problems = ProductionGuard::problems([...self::SAFE_APP, 'key' => 'base64:trop-court'], self::SAFE_DB);

        self::assertCount(1, $problems);
        self::assertStringContainsString('APP_KEY', $problems[0]);
    }

    #[Test]
    public function lePosteDeDeveloppementNEstPasBloque(): void
    {
        self::assertSame([], ProductionGuard::problems(['env' => 'local', 'debug' => true, 'url' => 'http://127.0.0.1'], ['username' => 'root', 'password' => '']));
    }

    #[Test]
    public function uneLectureEnHttpEstRedirigeeVersHttpsSurLeDomaineConfigure(): void
    {
        $middleware = new HttpsMiddleware(true, 'https://bo.rimco-motors.com');
        $request = self::request('GET', '/leads?page=2', ['HTTP_HOST' => 'site-pirate.example']);

        $response = $middleware->process($request, static fn(): Response => Response::html('ok'));

        self::assertSame(301, $response->status());
        // Le domaine vient d'APP_URL, jamais de l'en-tête Host envoyé par le client.
        self::assertSame('https://bo.rimco-motors.com/leads?page=2', $response->header('Location'));
    }

    #[Test]
    public function uneEcritureEnHttpEstRefusee(): void
    {
        $middleware = new HttpsMiddleware(true, 'https://bo.rimco-motors.com');

        $response = $middleware->process(self::request('POST', '/login'), static fn(): Response => Response::html('ok'));

        self::assertSame(403, $response->status());
    }

    #[Test]
    public function uneRequeteHttpsPasseNormalement(): void
    {
        $middleware = new HttpsMiddleware(true, 'https://bo.rimco-motors.com');

        $response = $middleware->process(self::request('POST', '/login', ['HTTPS' => 'on']), static fn(): Response => Response::html('ok'));

        self::assertSame(200, $response->status());
    }

    #[Test]
    public function lesJournauxMasquentEmailsEtTelephones(): void
    {
        $message = "SQLSTATE[23000]: Duplicate entry 'awa.kone@gmail.com' for key 'email', tel +225 07 08 09 10 11";
        $redacted = Logger::redact($message);

        self::assertStringNotContainsString('awa.kone@gmail.com', $redacted);
        self::assertStringNotContainsString('07 08 09 10 11', $redacted);
        self::assertStringContainsString('SQLSTATE[23000]', $redacted, 'Le code d\'erreur utile reste lisible.');
    }

    #[Test]
    public function lesJournauxGardentDatesEtIdentifiants(): void
    {
        $text = 'Rendez-vous 0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b le 2026-11-17 à 10:30';

        self::assertSame($text, Logger::redact($text));
    }

    #[Test]
    public function laRotationGardeSeptJoursQuatreSemainesSixMois(): void
    {
        $directory = sys_get_temp_dir() . '/rimco-backup-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $day = new \DateTimeImmutable('2026-11-17 02:00:00');

        // Une sauvegarde par jour pendant 400 jours
        for ($i = 0; $i < 400; ++$i) {
            touch($directory . '/backup-rimco-' . $day->modify("-{$i} days")->format('Y-m-d_His') . '.sql.gz.enc');
        }

        $backup = new DatabaseBackup(
            ['host' => '127.0.0.1', 'port' => 3306, 'database' => 'rimco', 'username' => 'u', 'password' => 'p'],
            $directory,
            '',
            'mysqldump',
            'mysql',
            false,
        );
        $backup->rotate();
        $left = glob($directory . '/*') ?: [];

        self::assertGreaterThanOrEqual(7, count($left));
        self::assertLessThanOrEqual(7 + 4 + 6, count($left));
        self::assertFileExists($directory . '/backup-rimco-2026-11-17_020000.sql.gz.enc', 'La plus récente est toujours gardée.');
        self::assertFileDoesNotExist($directory . '/backup-rimco-' . $day->modify('-399 days')->format('Y-m-d_His') . '.sql.gz.enc');

        array_map('unlink', $left);
        rmdir($directory);
    }

    #[Test]
    public function uneSauvegardeEnProductionSansPhraseSecreteEstRefusee(): void
    {
        $backup = new DatabaseBackup(
            ['host' => '127.0.0.1', 'port' => 3306, 'database' => 'rimco', 'username' => 'u', 'password' => 'p'],
            sys_get_temp_dir(),
            '',
            'mysqldump',
            'mysql',
            true,
        );

        $this->expectExceptionMessage('BACKUP_PASSPHRASE est obligatoire');
        $backup->backup();
    }

    /**
     * @param array<string, string> $server
     */
    private static function request(string $method, string $uri, array $server = []): Request
    {
        return new Request(
            method: $method,
            path: (string) parse_url($uri, PHP_URL_PATH),
            server: ['REQUEST_URI' => $uri, ...$server],
        );
    }
}
