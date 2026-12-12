<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Notifications\NotificationRepository;
use App\Modules\Users\AuthService;
use App\Modules\Users\UserRepository;

/**
 * Exige un utilisateur connecté et actif. Disponible ensuite via $request->attribute('user').
 */
final class AuthMiddleware implements Middleware
{
    /** Pages accessibles tant que la double authentification obligatoire n'est pas configurée. */
    private const array MFA_SETUP_PATHS = ['/compte/mfa', '/logout'];

    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
        private readonly View $view,
        private readonly NotificationRepository $notifications,
    ) {}

    public function process(Request $request, callable $next, array $args = []): Response
    {
        $userId = $this->session->get(AuthService::SESSION_KEY);
        $user = is_string($userId) ? $this->users->findActiveById($userId) : null;

        // Mot de passe changé depuis la connexion (ex. après une fuite) : cette session n'est plus valable.
        if ($user !== null) {
            $expected = $this->users->passwordHash($user->id);
            $fingerprint = $this->session->get(AuthService::PASSWORD_FINGERPRINT_KEY);

            if ($expected === null || !is_string($fingerprint) || !hash_equals(AuthService::fingerprint($expected), $fingerprint)) {
                $this->session->remove(AuthService::SESSION_KEY);
                $this->session->remove(AuthService::PASSWORD_FINGERPRINT_KEY);
                $user = null;
            }
        }

        if ($user === null) {
            if ($request->expectsJson()) {
                throw HttpException::unauthorized();
            }

            return Response::redirect('/login');
        }

        // Rôle qui exige la double authentification et ne l'a pas encore : seule sa configuration est accessible.
        if ($user->mustSetUpMfa() && !in_array($request->path, self::MFA_SETUP_PATHS, true)) {
            if ($request->expectsJson()) {
                throw HttpException::forbidden('Configure d\'abord la double authentification (Mon compte).');
            }

            return Response::redirect('/compte/mfa');
        }

        $this->view->share('currentUser', $user);
        $this->view->share('unreadNotifications', $this->notifications->unreadCount($user->id));
        $this->view->share('currentPath', $request->path);

        return $next($request->withAttribute('user', $user));
    }
}
