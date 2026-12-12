<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Sites\SiteRepository;

/**
 * « Mon compte » : rôle et sites (lecture), changement de mot de passe, configuration de la double authentification.
 */
final class AccountController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly MfaService $mfa,
        private readonly SiteRepository $sites,
        private readonly AuditLog $audit,
        private readonly Session $session,
        private readonly View $view,
    ) {}

    public function show(Request $request): Response
    {
        $user = $this->user($request);

        return $this->page($user, []);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->user($request);
        $current = $request->input('current_password');

        if (!is_string($current) || !$this->auth->passwordMatches($user->id, $current)) {
            return $this->page($user, ['current_password' => 'Mot de passe actuel incorrect.'], 422);
        }

        try {
            $this->auth->setPassword($user->id, $request->all());
        } catch (ValidationException $exception) {
            return $this->page($user, $exception->errors, 422);
        }

        $this->auth->refreshFingerprint($user->id);
        $this->audit->record($user->id, AuditAction::MotDePasseModifie, 'user', $user->id, contexte: ['via' => 'mon compte']);
        $this->session->flash('success', 'Mot de passe modifié. Tes autres sessions ouvertes ont été fermées.');

        return Response::redirect('/compte');
    }

    public function showMfa(Request $request): Response
    {
        $user = $this->user($request);

        if ($user->mfaEnabled) {
            return Response::redirect('/compte');
        }

        return $this->mfaPage($user, null);
    }

    public function confirmMfa(Request $request): Response
    {
        $user = $this->user($request);

        if ($user->mfaEnabled) {
            return Response::redirect('/compte');
        }

        $code = $request->input('code');
        $codes = is_string($code) ? $this->mfa->confirmSetup($user, $code) : null;

        if ($codes === null) {
            return $this->mfaPage($user, 'Code incorrect. Vérifie l\'heure de ton téléphone et saisis le code affiché maintenant.', 422);
        }

        return Response::html($this->view->render('Users::mfa-recovery', [
            'title' => 'Codes de secours',
            'codes' => $codes,
        ]))->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @param array<string, string> $errors
     */
    private function page(User $user, array $errors, int $status = 200): Response
    {
        return Response::html($this->view->render('Users::account', [
            'title' => 'Mon compte',
            'user' => $user,
            'siteNoms' => array_map(static fn($site): string => $site->nom, $user->role->seesAllSites() ? [] : $this->sites->all($user->siteIds)),
            'errors' => $errors,
            'minLength' => UserSchema::PASSWORD_MIN,
        ]), $status);
    }

    private function mfaPage(User $user, ?string $error, int $status = 200): Response
    {
        $secret = $this->mfa->setupSecret();

        return Response::html($this->view->render('Users::mfa-setup', [
            'title' => 'Double authentification',
            'secret' => Totp::formatSecret($secret),
            'uri' => Totp::uri(MfaService::ISSUER, $user->email, $secret),
            'required' => $user->role->requiresMfa(),
            'error' => $error,
        ]), $status)->withHeader('Cache-Control', 'no-store');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->attribute('user');
    }
}
