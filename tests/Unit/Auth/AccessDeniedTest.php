<?php

declare(strict_types=1);

namespace Tests\Unit\Auth;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Routing\Router;
use App\Middleware\CanMiddleware;
use App\Modules\Users\User;
use App\Shared\Auth\Policy;
use App\Shared\Enums\Permission;
use App\Shared\Enums\Role;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Accès refusé côté serveur : chaque page sensible déclare sa permission, et CanMiddleware répond 403
 * (et l'écrit dans le journal d'audit) pour tout rôle qui ne l'a pas — même si le lien n'apparaît pas dans le menu.
 */
final class AccessDeniedTest extends TestCase
{
    /** Préfixes de chemins qui DOIVENT déclarer une permission. */
    private const array PROTECTED_PREFIXES = ['/leads', '/entretien', '/utilisateurs', '/audit', '/api-docs', '/medias'];

    #[Test]
    public function chaquePageSensibleDeclareUnePermission(): void
    {
        foreach ($this->adminRoutes() as $route) {
            $isProtected = array_filter(self::PROTECTED_PREFIXES, static fn(string $p): bool => str_starts_with($route->path, $p)) !== [];

            if (!$isProtected) {
                continue;
            }

            $declarations = array_filter($route->middleware, static fn(string $m): bool => str_starts_with($m, CanMiddleware::class . ':'));
            self::assertNotEmpty($declarations, sprintf('%s %s sans permission', implode('|', $route->methods), $route->path));

            foreach ($declarations as $declaration) {
                foreach (explode(',', substr($declaration, strlen(CanMiddleware::class) + 1)) as $value) {
                    self::assertNotNull(Permission::tryFrom($value), sprintf('Permission inconnue « %s » sur %s', $value, $route->path));
                }
            }
        }
    }

    #[Test]
    public function leMiddlewareRefuseChaqueRoleSansLaPermissionEtJournaliseLeRefus(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $db = $app->get(Database::class);
            $db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        try {
            $middleware = $app->get(CanMiddleware::class);

            foreach (Role::cases() as $role) {
                $user = $this->createUser($db, $role);

                foreach (Permission::cases() as $permission) {
                    $request = (new Request('GET', '/test/' . $permission->value))->withAttribute('user', $user);
                    $allowed = Policy::allows($role, $permission);

                    try {
                        $response = $middleware->process($request, static fn(Request $r): Response => Response::html('ok'), [$permission->value]);
                        self::assertTrue($allowed, sprintf('%s a passé %s', $role->value, $permission->value));
                        self::assertSame(200, $response->status());
                    } catch (HttpException $exception) {
                        self::assertFalse($allowed, sprintf('%s refusé à tort pour %s', $role->value, $permission->value));
                        self::assertSame(403, $exception->status);
                    }
                }

                $refusals = (int) $db->fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'ACCES_REFUSE' AND user_id = ?", [$user->id]);
                self::assertSame(count(Permission::cases()) - count(Policy::permissionsOf($role)), $refusals, $role->value);
            }
        } finally {
            $db->pdo()->rollBack();
        }
    }

    #[Test]
    public function sansUtilisateurLaRequeteEstRefusee(): void
    {
        $app = Application::boot(dirname(__DIR__, 3));

        $this->expectException(HttpException::class);
        $app->get(CanMiddleware::class)->process(new Request('GET', '/audit'), static fn(Request $r): Response => Response::html('ok'), ['audit.read']);
    }

    /**
     * @return list<\App\Core\Routing\Route>
     */
    private function adminRoutes(): array
    {
        $router = new Router();
        $register = require dirname(__DIR__, 3) . '/routes/admin.php';
        $register($router);

        return $router->routes();
    }

    private function createUser(Database $db, Role $role): User
    {
        $id = Uuid::v7();
        $db->execute(
            'INSERT INTO users (id, email, nom, password_hash, role) VALUES (?, ?, ?, ?, ?)',
            [$id, 'deny-' . substr($id, -12) . '@rimco.test', 'Refus ' . $role->label(), '!', $role->value],
        );

        return new User($id, 'deny@rimco.test', 'Refus', $role, []);
    }
}
