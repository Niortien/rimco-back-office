<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;

/**
 * Pages publiques des liens à usage unique : accepter une invitation, choisir un nouveau mot de passe.
 *
 * Le jeton ne reste pas dans l'adresse : à la première visite il passe en session et le navigateur est redirigé
 * vers une adresse sans jeton (il n'apparaît plus dans l'historique ni dans l'en-tête Referer).
 */
final class InvitationController
{
    private const string SESSION_PREFIX = 'pending_token_';

    public function __construct(
        private readonly UserAdminService $admin,
        private readonly UserTokenRepository $tokens,
        private readonly Session $session,
        private readonly View $view,
    ) {}

    public function captureInvitation(Request $request): Response
    {
        return $this->capture($request, TokenType::Invitation, '/invitation');
    }

    public function captureReset(Request $request): Response
    {
        return $this->capture($request, TokenType::Reinitialisation, '/mot-de-passe/nouveau');
    }

    public function showInvitation(Request $request): Response
    {
        return $this->form(TokenType::Invitation, '/invitation', []);
    }

    public function showReset(Request $request): Response
    {
        return $this->form(TokenType::Reinitialisation, '/mot-de-passe/nouveau', []);
    }

    public function acceptInvitation(Request $request): Response
    {
        return $this->redeem($request, TokenType::Invitation, '/invitation', 'Mot de passe enregistré : ton compte est prêt. Connecte-toi.');
    }

    public function acceptReset(Request $request): Response
    {
        return $this->redeem($request, TokenType::Reinitialisation, '/mot-de-passe/nouveau', 'Nouveau mot de passe enregistré. Connecte-toi.');
    }

    private function capture(Request $request, TokenType $type, string $cleanPath): Response
    {
        $token = strtolower($request->param('token'));

        if ($this->tokens->findUserId($token, $type) === null) {
            return $this->invalid();
        }

        $this->session->regenerate();
        $this->session->set(self::SESSION_PREFIX . $type->value, $token);

        return Response::redirect($cleanPath);
    }

    /**
     * @param array<string, string> $errors
     */
    private function form(TokenType $type, string $action, array $errors, int $status = 200): Response
    {
        if ($this->pendingToken($type) === null) {
            return $this->invalid();
        }

        return Response::html($this->view->render('Users::set-password', [
            'title' => $type === TokenType::Invitation ? 'Activer mon compte' : 'Nouveau mot de passe',
            'heading' => $type === TokenType::Invitation ? 'Bienvenue sur le back-office RIMCO' : 'Choisis un nouveau mot de passe',
            'action' => $action,
            'errors' => $errors,
            'minLength' => UserSchema::PASSWORD_MIN,
        ], 'layouts/guest'), $status)->withHeader('Cache-Control', 'no-store');
    }

    private function redeem(Request $request, TokenType $type, string $action, string $success): Response
    {
        $token = $this->pendingToken($type);

        if ($token === null) {
            return $this->invalid();
        }

        try {
            $this->admin->redeem($token, $type, $request->all());
        } catch (ValidationException $exception) {
            return $this->form($type, $action, $exception->errors, 422);
        } catch (HttpException) {
            $this->session->remove(self::SESSION_PREFIX . $type->value);

            return $this->invalid();
        }

        $this->session->remove(self::SESSION_PREFIX . $type->value);
        $this->session->flash('success', $success);

        return Response::redirect('/login');
    }

    private function pendingToken(TokenType $type): ?string
    {
        $token = $this->session->get(self::SESSION_PREFIX . $type->value);

        return is_string($token) && $this->tokens->findUserId($token, $type) !== null ? $token : null;
    }

    private function invalid(): Response
    {
        return Response::html($this->view->render('Users::link-invalid', ['title' => 'Lien invalide'], 'layouts/guest'), 410)
            ->withHeader('Cache-Control', 'no-store');
    }
}
