<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use App\Core\Application;
use App\Core\Database;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditContext;
use App\Modules\Audit\AuditLog;
use App\Modules\Audit\AuditResultat;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Journal d'audit : aucun secret ni donnée personnelle n'y entre, même si l'appelant en passe par erreur.
 */
final class AuditLogTest extends TestCase
{
    #[Test]
    public function leNettoyageRetireLesClesSensiblesEtMasqueLesCoordonnees(): void
    {
        $clean = AuditLog::sanitize([
            'password' => 'Secret123!',
            'mot_de_passe' => 'x',
            'token' => 'abc',
            'api_key' => 'k',
            'mfa_secret' => 'GEZD',
            'code' => '123456',
            'email' => 'client@exemple.ci',
            'telephone' => '+225 07 00 00 00 00',
            'role' => 'MARKETEER',
            'note' => 'Écrire à client@exemple.ci ou au +225 07 00 00 00 00 le 2026-12-12',
            'sites' => ['a', 'b'],
            'actif' => true,
        ]);

        self::assertSame(['role', 'note', 'sites', 'actif'], array_keys($clean));
        self::assertSame('MARKETEER', $clean['role']);
        self::assertIsString($clean['note']);
        self::assertStringNotContainsString('client@exemple.ci', $clean['note']);
        self::assertStringNotContainsString('07 00 00', $clean['note']);
        self::assertStringContainsString('2026-12-12', $clean['note']);
        self::assertSame(['a', 'b'], $clean['sites']);
        self::assertTrue($clean['actif']);
    }

    #[Test]
    public function lesValeursLonguesSontCoupeesEtLesNiveauxProfondsResumes(): void
    {
        $clean = AuditLog::sanitize(['texte' => str_repeat('a', 500), 'liste' => ['x' => ['y' => 'z']]]);

        self::assertIsString($clean['texte']);
        self::assertSame(200, mb_strlen($clean['texte']));
        self::assertSame(['x' => '[…]'], $clean['liste']);
    }

    #[Test]
    public function uneLigneEcriteNeContientAucunSecret(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $db = $app->get(Database::class);
            $db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        try {
            $context = $app->get(AuditContext::class);
            $context->fill('203.0.113.7', str_repeat('Mozilla ', 40));
            $app->get(AuditLog::class)->record(null, AuditAction::ConnexionEchouee, 'compte', 'abc123', AuditResultat::Echec, [
                'password' => 'Secret123!',
                'email' => 'x@y.ci',
                'raison' => 'mot de passe faux',
            ]);

            $row = $db->fetchOne("SELECT * FROM audit_logs WHERE ressource_id = 'abc123' ORDER BY created_at DESC LIMIT 1");
            self::assertNotNull($row);
            self::assertSame('CONNEXION_ECHOUEE', $row['action']);
            self::assertSame('ECHEC', $row['resultat']);
            self::assertSame('203.0.113.7', $row['ip']);
            self::assertSame(160, mb_strlen((string) $row['user_agent']));

            $all = json_encode($row, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('Secret123', $all);
            self::assertStringNotContainsString('x@y.ci', $all);
            self::assertStringContainsString('mot de passe faux', (string) $row['contexte']);
        } finally {
            $db->pdo()->rollBack();
        }
    }
}
