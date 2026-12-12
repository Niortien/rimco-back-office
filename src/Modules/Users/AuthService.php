<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Modules\Sites\SiteRepository;
use App\Shared\Enums\Role;

final class AuthService
{
    public const string SESSION_KEY = 'user_id';
    public const string PASSWORD_FINGERPRINT_KEY = 'user_pwd_fp';
    /** Connexion en attente du code de double authentification : [id, empreinte, horodatage]. */
    public const string MFA_PENDING_KEY = 'mfa_pending';
    /** Délai pour saisir le code après le mot de passe. */
    public const int MFA_PENDING_TTL = 300;

    /** Coût bcrypt : chaque +1 double le temps de calcul. 12 ≈ 0,2 s par vérification. */
    private const array BCRYPT_OPTIONS = ['cost' => 12];
    private const int BCRYPT_MAX_BYTES = 72;

    public function __construct(
        private readonly UserRepository $users,
        private readonly SiteRepository $sites,
        private readonly Session $session,
        private readonly Validator $validator,
        private readonly MfaService $mfa,
    ) {}

    /**
     * Vérifie les identifiants et ouvre la session. Retourne null si l'e-mail ou le mot de passe est faux,
     * sans dire lequel des deux (évite de révéler quels e-mails existent).
     *
     * Si le compte a la double authentification, la session n'est PAS ouverte : la connexion attend le code
     * (User::$mfaEnabled est vrai, voir completeMfa()).
     *
     * @param array<string, mixed> $input
     */
    public function attempt(array $input): ?User
    {
        $data = $this->validator->validate($input, UserSchema::login());
        $credentials = $this->users->findCredentialsByEmail((string) $data['email']);

        // Même coût de calcul quand l'e-mail n'existe pas : le temps de réponse ne trahit rien.
        $hash = $credentials['password_hash'] ?? self::hash('dummy-password');

        if (!password_verify((string) $data['password'], $hash) || $credentials === null) {
            return null;
        }

        // Si le coût bcrypt est augmenté un jour, les anciens hashs sont mis à jour à la connexion suivante.
        $currentHash = $credentials['password_hash'];

        if (password_needs_rehash($currentHash, PASSWORD_BCRYPT, self::BCRYPT_OPTIONS)) {
            $currentHash = self::hash((string) $data['password']);
            $this->users->updatePasswordHash($credentials['id'], $currentHash);
        }

        $user = $this->users->findActiveById($credentials['id']);

        if ($user === null) {
            return null;
        }

        $this->session->regenerate();

        if ($user->mfaEnabled) {
            $this->session->remove(self::SESSION_KEY);
            $this->session->set(self::MFA_PENDING_KEY, [$user->id, self::fingerprint($currentHash), time()]);

            return $user;
        }

        $this->openSession($user->id, $currentHash);

        return $user;
    }

    /**
     * Compte qui a donné son mot de passe et doit encore saisir son code (null si rien en attente ou délai dépassé).
     */
    public function pendingMfaUserId(): ?string
    {
        $pending = $this->session->get(self::MFA_PENDING_KEY);

        if (!is_array($pending) || !is_string($pending[0] ?? null) || !is_int($pending[2] ?? null)) {
            return null;
        }

        if (time() - $pending[2] > self::MFA_PENDING_TTL) {
            $this->session->remove(self::MFA_PENDING_KEY);

            return null;
        }

        return $pending[0];
    }

    public function cancelPendingMfa(): void
    {
        $this->session->remove(self::MFA_PENDING_KEY);
    }

    /**
     * Deuxième étape : vérifie le code et ouvre la session. Null si le code est faux ou si rien n'est en attente.
     */
    public function completeMfa(string $code): ?User
    {
        $userId = $this->pendingMfaUserId();
        $pending = $this->session->get(self::MFA_PENDING_KEY);
        $hash = $userId === null ? null : $this->users->passwordHash($userId);

        // Mot de passe changé entre les deux étapes : on recommence depuis le début.
        if ($userId === null || $hash === null || !is_array($pending) || !hash_equals(self::fingerprint($hash), (string) ($pending[1] ?? ''))) {
            $this->cancelPendingMfa();

            return null;
        }

        if (!$this->mfa->verifyLogin($userId, $code)) {
            return null;
        }

        $this->session->regenerate();
        $this->cancelPendingMfa();
        $this->openSession($userId, $hash);

        return $this->users->findActiveById($userId);
    }

    /**
     * Change le mot de passe d'un compte (invitation, réinitialisation, « Mon compte »). Valide la règle commune
     * et la confirmation. Les autres sessions ouvertes de ce compte tombent (empreinte différente).
     *
     * @param array<string, mixed> $input password, password_confirmation
     */
    public function setPassword(string $userId, array $input): void
    {
        $data = $this->validator->validate($input, UserSchema::newPassword());

        if (!hash_equals((string) $data['password'], (string) $data['password_confirmation'])) {
            throw new ValidationException(['password_confirmation' => 'Les deux mots de passe ne sont pas identiques.']);
        }

        self::assertBcryptLength((string) $data['password']);
        $this->users->updatePasswordHash($userId, self::hash((string) $data['password']));
    }

    /**
     * Après un changement de mot de passe par la personne connectée : garde SA session ouverte.
     */
    public function refreshFingerprint(string $userId): void
    {
        $hash = $this->users->passwordHash($userId);

        if ($hash !== null) {
            $this->session->regenerate();
            $this->session->set(self::PASSWORD_FINGERPRINT_KEY, self::fingerprint($hash));
        }
    }

    public function passwordMatches(string $userId, string $password): bool
    {
        $hash = $this->users->passwordHash($userId);

        return $hash !== null && password_verify($password, $hash);
    }

    private function openSession(string $userId, string $passwordHash): void
    {
        $this->session->set(self::SESSION_KEY, $userId);
        // Empreinte du mot de passe au moment de la connexion : s'il change, toutes les sessions ouvertes tombent.
        $this->session->set(self::PASSWORD_FINGERPRINT_KEY, self::fingerprint($passwordHash));
        $this->users->touchLastLogin($userId);
    }

    /**
     * Empreinte d'une empreinte bcrypt : sert seulement à savoir si le mot de passe a changé, ne révèle rien.
     */
    public static function fingerprint(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    /**
     * Création d'un compte (utilisée par la console).
     *
     * @param array<string, mixed> $input
     * @param list<string>         $siteCodes
     *
     * @return string identifiant du compte créé
     */
    public function createUser(array $input, array $siteCodes): string
    {
        $data = $this->validator->validate($input, UserSchema::create());
        self::assertBcryptLength((string) $data['password']);

        if ($this->users->emailExists((string) $data['email'])) {
            throw HttpException::conflict('Un compte existe déjà avec cet e-mail.');
        }

        /** @var Role $role */
        $role = $data['role'];
        $siteIds = [];

        foreach ($siteCodes as $code) {
            $site = $this->sites->findByCode($code) ?? throw HttpException::notFound(sprintf('Site « %s » introuvable.', $code));
            $siteIds[] = $site->id;
        }

        return $this->users->create(
            (string) $data['email'],
            (string) $data['nom'],
            self::hash((string) $data['password']),
            $role,
            $siteIds,
        );
    }

    /**
     * Change le mot de passe d'un compte (utilisée par la console : php bin/console.php user:password).
     *
     * @param array<string, mixed> $input email, password
     */
    public function changePassword(array $input): void
    {
        $data = $this->validator->validate($input, UserSchema::changePassword());
        self::assertBcryptLength((string) $data['password']);

        $credentials = $this->users->findCredentialsByEmail((string) $data['email'])
            ?? throw HttpException::notFound('Aucun compte actif avec cet e-mail.');

        $this->users->updatePasswordHash($credentials['id'], self::hash((string) $data['password']));
    }

    /**
     * Mots de passe stockés avec bcrypt, coût 12 (2^12 tours) : lent à casser, rapide à vérifier pour un humain.
     * Seule l'empreinte est enregistrée en base ($2y$12$…), jamais le mot de passe.
     */
    private static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, self::BCRYPT_OPTIONS);
    }

    /**
     * bcrypt ignore tout ce qui dépasse 72 octets : on le refuse plutôt que de tronquer sans prévenir.
     */
    private static function assertBcryptLength(string $password): void
    {
        if (strlen($password) > self::BCRYPT_MAX_BYTES) {
            throw new ValidationException(['password' => 'Mot de passe trop long (72 caractères maximum, moins avec des accents).']);
        }
    }
}
