<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\ValidationException;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Audit\AuditResultat;

final class AuthController
{
    /**
     * Anti force brute : 5 ÉCHECS par compte et par adresse IP sur 15 minutes.
     * Une connexion réussie remet le compteur à zéro (seuls les échecs comptent).
     */
    private const int MAX_FAILURES = 5;
    private const int FAILURE_WINDOW = 900;

    /**
     * Anti force brute « distribuée » : un robot qui change d'adresse IP à chaque essai reste limité
     * à 20 échecs par heure sur un même compte, toutes adresses confondues.
     */
    private const int MAX_ACCOUNT_FAILURES = 20;
    private const int ACCOUNT_FAILURE_WINDOW = 3600;

    /** Double authentification : 5 codes faux par compte sur 15 minutes, puis retour à l'étape mot de passe. */
    private const int MAX_MFA_FAILURES = 5;

    public function __construct(
        private readonly AuthService $auth,
        private readonly RateLimiter $limiter,
        private readonly Session $session,
        private readonly View $view,
        private readonly Logger $logger,
        private readonly AuditLog $audit,
    ) {}

    public function showLogin(Request $request): Response
    {
        if (is_string($this->session->get(AuthService::SESSION_KEY))) {
            return Response::redirect('/');
        }

        return Response::html($this->view->render('Users::login', [
            'title' => 'Connexion',
            'email' => $this->session->getFlash('email', ''),
        ], 'layouts/guest'));
    }

    public function login(Request $request): Response
    {
        $email = $request->input('email');
        $email = is_string($email) ? trim($email) : '';
        $key = 'login-failures|' . mb_strtolower($email) . '|' . $request->ip();
        $accountKey = 'login-failures-account|' . mb_strtolower($email);

        $wait = max(
            $this->limiter->availableIn($key, self::MAX_FAILURES, self::FAILURE_WINDOW),
            $this->limiter->availableIn($accountKey, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_FAILURE_WINDOW),
        );

        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);

            return $this->backToLogin($email, sprintf(
                'Trop de tentatives échouées. Réessaie dans %d minute%s.',
                $minutes,
                $minutes > 1 ? 's' : '',
            ));
        }

        try {
            $user = $this->auth->attempt($request->all());
        } catch (ValidationException) {
            $user = null;
        }

        if ($user === null) {
            $this->limiter->hit($key, self::MAX_FAILURES, self::FAILURE_WINDOW);
            $this->limiter->hit($accountKey, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_FAILURE_WINDOW);

            // Le compte n'est identifié que par une empreinte : jamais l'e-mail en clair dans les journaux.
            $fingerprint = substr(hash('sha256', mb_strtolower($email)), 0, 16);
            $this->audit->record(null, AuditAction::ConnexionEchouee, 'compte', $fingerprint, AuditResultat::Echec);

            if ($this->limiter->availableIn($accountKey, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_FAILURE_WINDOW) > 0) {
                $this->logger->info('Connexion bloquée : trop d\'échecs sur un même compte', ['compte' => $fingerprint]);
                $this->audit->record(null, AuditAction::ConnexionBloquee, 'compte', $fingerprint, AuditResultat::Refus);
            }

            return $this->backToLogin($email, 'E-mail ou mot de passe incorrect.');
        }

        $this->limiter->clear($key);
        $this->limiter->clear($accountKey);

        if ($user->mfaEnabled) {
            return Response::redirect('/login/mfa');
        }

        $this->audit->record($user->id, AuditAction::ConnexionReussie, 'user', $user->id);
        $this->session->flash('success', sprintf('Bienvenue, %s.', $user->nom));

        return Response::redirect($user->mustSetUpMfa() ? '/compte/mfa' : '/');
    }

    public function showMfa(Request $request): Response
    {
        if ($this->auth->pendingMfaUserId() === null) {
            return Response::redirect('/login');
        }

        return Response::html($this->view->render('Users::login-mfa', ['title' => 'Code de vérification'], 'layouts/guest'));
    }

    public function verifyMfa(Request $request): Response
    {
        $userId = $this->auth->pendingMfaUserId();

        if ($userId === null) {
            $this->session->flash('error', 'Délai dépassé : reconnecte-toi.');

            return Response::redirect('/login');
        }

        $key = 'mfa-failures|' . $userId;

        if ($this->limiter->availableIn($key, self::MAX_MFA_FAILURES, self::FAILURE_WINDOW) > 0) {
            $this->auth->cancelPendingMfa();
            $this->session->flash('error', 'Trop de codes incorrects. Réessaie dans quelques minutes.');

            return Response::redirect('/login');
        }

        $code = $request->input('code');
        $user = is_string($code) ? $this->auth->completeMfa($code) : null;

        if ($user === null) {
            $this->limiter->hit($key, self::MAX_MFA_FAILURES, self::FAILURE_WINDOW);
            $this->audit->record($userId, AuditAction::MfaEchec, 'user', $userId, AuditResultat::Echec, ['etape' => 'connexion']);
            $this->session->flash('error', 'Code incorrect.');

            return Response::redirect($this->auth->pendingMfaUserId() === null ? '/login' : '/login/mfa');
        }

        $this->limiter->clear($key);
        $this->audit->record($user->id, AuditAction::ConnexionReussie, 'user', $user->id, contexte: ['mfa' => true]);
        $this->session->flash('success', sprintf('Bienvenue, %s.', $user->nom));

        return Response::redirect('/');
    }

    public function logout(Request $request): Response
    {
        $user = $request->attribute('user');

        if ($user instanceof User) {
            $this->audit->record($user->id, AuditAction::Deconnexion, 'user', $user->id);
        }

        $this->auth->logout();

        // Nouvelle session vierge, uniquement pour afficher la confirmation sur la page de connexion.
        $this->session->start($request->isSecure());
        $this->session->flash('success', 'Tu es déconnecté.');

        return Response::redirect('/login');
    }

    private function backToLogin(string $email, string $message): Response
    {
        $this->session->flash('error', $message);
        $this->session->flash('email', $email);

        return Response::redirect('/login');
    }
}
