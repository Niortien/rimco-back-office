<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Modules\Users\TokenType;
use App\Modules\Users\User;
use App\Modules\Users\UserAdminService;
use App\Modules\Users\UserRepository;
use App\Modules\Users\UserTokenRepository;
use App\Shared\Enums\Role;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Gestion des comptes : droits (Super Admin seulement), garde-fous, liens à usage unique, journal d'audit.
 * Test d'intégration : tout se passe dans une transaction annulée à la fin.
 */
final class UserAdminServiceTest extends TestCase
{
    private Database $db;
    private UserAdminService $service;
    private UserRepository $users;
    private UserTokenRepository $tokens;
    private User $admin;
    private string $siteId;
    private string $suffix;

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->service = $app->get(UserAdminService::class);
        $this->users = $app->get(UserRepository::class);
        $this->tokens = $app->get(UserTokenRepository::class);
        $this->suffix = substr(Uuid::v7(), -8);
        $this->siteId = Uuid::v7();
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$this->siteId, 'usr-' . $this->suffix, 'Site usr', 'usr-' . $this->suffix . '.test', hash('sha256', $this->siteId)],
        );
        $this->admin = $this->createUser(Role::SuperAdmin, []);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function seulUnSuperAdminGereLesComptes(): void
    {
        foreach ([Role::DirectionMarketing, Role::Marketeer, Role::Commercial] as $role) {
            $actor = $this->createUser($role, [$this->siteId]);

            try {
                $this->service->invite($actor, ['email' => 'x' . $role->value . $this->suffix . '@rimco.test', 'nom' => 'X', 'role' => 'COMMERCIAL']);
                self::fail('Invitation acceptée pour ' . $role->value);
            } catch (HttpException $exception) {
                self::assertSame(403, $exception->status, $role->value);
            }

            $this->expectForbidden(fn() => $this->service->list($actor));
            $this->expectForbidden(fn() => $this->service->changeRole($actor, $this->admin->id, 'COMMERCIAL'));
        }
    }

    #[Test]
    public function linvitationCreeUnCompteSansMotDePasseEtUnLienAUsageUnique(): void
    {
        $email = 'invite-' . $this->suffix . '@rimco.test';
        $result = $this->service->invite($this->admin, ['email' => $email, 'nom' => 'Awa Koné', 'role' => 'MARKETEER', 'sites' => [$this->siteId]]);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['token']);
        $summary = $this->users->findSummary($result['id']);
        self::assertNotNull($summary);
        self::assertTrue($summary->invitationEnAttente);
        self::assertSame(Role::Marketeer, $summary->role);
        self::assertSame([$this->siteId], $summary->siteIds);
        self::assertNull($this->users->findCredentialsByEmail($email), 'Un compte invité ne peut pas se connecter.');

        // Le jeton n'est jamais stocké en clair.
        self::assertNull($this->db->fetchValue('SELECT 1 FROM user_tokens WHERE token_hash = ?', [$result['token']]));
        self::assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'UTILISATEUR_INVITE' AND ressource_id = ?", [$result['id']]));

        $this->service->redeem($result['token'], TokenType::Invitation, ['password' => 'MotDePasse-2026', 'password_confirmation' => 'MotDePasse-2026']);
        self::assertNotNull($this->users->findCredentialsByEmail($email));

        // Deuxième utilisation : refusée.
        try {
            $this->service->redeem($result['token'], TokenType::Invitation, ['password' => 'Autre-2026-xx', 'password_confirmation' => 'Autre-2026-xx']);
            self::fail('Le lien a servi deux fois.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status);
        }
    }

    #[Test]
    public function unJetonExpireOuRemplaceNeMarchePlus(): void
    {
        $target = $this->createUser(Role::Commercial, [$this->siteId]);
        $first = $this->tokens->issue($target->id, TokenType::Reinitialisation, $this->admin->id);
        $second = $this->tokens->issue($target->id, TokenType::Reinitialisation, $this->admin->id);

        self::assertNull($this->tokens->findUserId($first, TokenType::Reinitialisation), 'Ancien lien remplacé.');
        self::assertSame($target->id, $this->tokens->findUserId($second, TokenType::Reinitialisation));
        self::assertNull($this->tokens->findUserId($second, TokenType::Invitation), 'Mauvais type de lien.');

        $this->db->execute('UPDATE user_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE user_id = ?', [$target->id]);
        self::assertNull($this->tokens->findUserId($second, TokenType::Reinitialisation), 'Lien expiré.');
    }

    #[Test]
    public function lesMotsDePasseDifferentsSontRefuses(): void
    {
        $target = $this->createUser(Role::Commercial, [$this->siteId]);
        $token = $this->tokens->issue($target->id, TokenType::Reinitialisation, $this->admin->id);

        $this->expectException(ValidationException::class);
        $this->service->redeem($token, TokenType::Reinitialisation, ['password' => 'MotDePasse-2026', 'password_confirmation' => 'Different-2026']);
    }

    #[Test]
    public function changementDeRoleJournaliseEtGardeFous(): void
    {
        $target = $this->createUser(Role::Marketeer, [$this->siteId]);
        $this->service->changeRole($this->admin, $target->id, 'DIRECTION_MARKETING');

        self::assertSame(Role::DirectionMarketing, $this->users->findSummary($target->id)?->role);
        $contexte = (string) $this->db->fetchValue("SELECT contexte FROM audit_logs WHERE action = 'ROLE_MODIFIE' AND ressource_id = ?", [$target->id]);
        self::assertStringContainsString('MARKETEER', $contexte);
        self::assertStringContainsString('DIRECTION_MARKETING', $contexte);

        // Son propre rôle : refusé.
        $this->expectForbidden(fn() => $this->service->changeRole($this->admin, $this->admin->id, 'COMMERCIAL'));
        // Se désactiver soi-même : refusé.
        $this->expectForbidden(fn() => $this->service->setActive($this->admin, $this->admin->id, false));
    }

    #[Test]
    public function leDernierSuperAdminActifNePeutPasEtreRetrogradeNiDesactive(): void
    {
        // Ne garde que deux Super Admin actifs dans cette transaction : $this->admin et $other.
        $this->db->execute('UPDATE users SET actif = 0 WHERE role = ? AND id <> ?', [Role::SuperAdmin->value, $this->admin->id]);
        $other = $this->createUser(Role::SuperAdmin, []);

        $this->service->setActive($other, $this->admin->id, false);
        self::assertSame(1, $this->users->countActiveSuperAdmins());

        try {
            $this->service->changeRole($this->createUser(Role::SuperAdmin, [], false), $other->id, 'COMMERCIAL');
            self::fail('Le dernier Super Admin actif a été rétrogradé.');
        } catch (HttpException $exception) {
            self::assertContains($exception->status, [403, 409]);
        }
    }

    #[Test]
    public function unCompteDesactiveNePassePlusLAuthentification(): void
    {
        $target = $this->createUser(Role::Commercial, [$this->siteId]);
        $this->service->setActive($this->admin, $target->id, false);

        self::assertNull($this->users->findActiveById($target->id));
        self::assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'UTILISATEUR_DESACTIVE' AND ressource_id = ?", [$target->id]));
    }

    #[Test]
    public function unSiteInconnuEstRefuse(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->invite($this->admin, ['email' => 'site-' . $this->suffix . '@rimco.test', 'nom' => 'Test', 'role' => 'COMMERCIAL', 'sites' => [Uuid::v7()]]);
    }

    /**
     * @param list<string> $siteIds
     */
    private function createUser(Role $role, array $siteIds, bool $actif = true): User
    {
        $id = Uuid::v7();
        $email = strtolower($role->value) . '-' . substr($id, -12) . '@rimco.test';
        $this->db->execute(
            'INSERT INTO users (id, email, nom, password_hash, role, actif) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $email, 'Test ' . $role->label(), password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), $role->value, $actif ? 1 : 0],
        );

        foreach ($siteIds as $siteId) {
            $this->db->execute('INSERT INTO user_sites (user_id, site_id) VALUES (?, ?)', [$id, $siteId]);
        }

        return new User($id, $email, 'Test ' . $role->label(), $role, $siteIds);
    }

    private function expectForbidden(callable $action): void
    {
        try {
            $action();
            self::fail('Action autorisée alors qu\'elle devait être refusée.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->status);
        }
    }
}
