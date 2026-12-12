<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Crypto;
use App\Core\Http\HttpException;
use App\Core\Session\Session;
use App\Modules\Audit\AuditAction;
use App\Modules\Audit\AuditLog;
use App\Modules\Audit\AuditResultat;

/**
 * Double authentification (TOTP). Le secret est chiffré avec APP_KEY avant d'être enregistré ; les codes de secours
 * sont stockés hachés (SHA-256) et affichés une seule fois.
 */
final class MfaService
{
    public const string ISSUER = 'RIMCO Back-office';
    private const string SETUP_KEY = 'mfa_setup_secret';
    private const int RECOVERY_COUNT = 8;

    public function __construct(
        private readonly UserRepository $users,
        private readonly Crypto $crypto,
        private readonly Session $session,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Secret en cours de configuration (gardé en session, enregistré seulement quand un premier code est validé).
     */
    public function setupSecret(): string
    {
        $secret = $this->session->get(self::SETUP_KEY);

        if (!is_string($secret) || $secret === '') {
            $secret = Totp::generateSecret();
            $this->session->set(self::SETUP_KEY, $secret);
        }

        return $secret;
    }

    /**
     * Valide le premier code et active la double authentification.
     *
     * @return list<string>|null codes de secours en clair (à afficher une fois), ou null si le code est faux
     */
    public function confirmSetup(User $user, string $code): ?array
    {
        if ($user->mfaEnabled) {
            throw HttpException::conflict('La double authentification est déjà activée sur ce compte.');
        }

        $secret = $this->setupSecret();
        $step = Totp::verify($secret, $code);

        if ($step === null) {
            $this->audit->record($user->id, AuditAction::MfaEchec, 'user', $user->id, AuditResultat::Echec, ['etape' => 'activation']);

            return null;
        }

        $codes = [];

        for ($i = 0; $i < self::RECOVERY_COUNT; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        }

        $this->users->enableMfa($user->id, $this->crypto->encrypt($secret), $step, array_map(self::hashRecovery(...), $codes));
        $this->session->remove(self::SETUP_KEY);
        $this->audit->record($user->id, AuditAction::MfaActivee, 'user', $user->id);

        return $codes;
    }

    /**
     * Vérifie un code TOTP (ou un code de secours, utilisable une seule fois) pour la connexion.
     */
    public function verifyLogin(string $userId, string $code): bool
    {
        $data = $this->users->mfaData($userId);

        if ($data === null || !$data['enabled'] || $data['secret'] === null) {
            return false;
        }

        $step = Totp::verify($this->crypto->decrypt($data['secret']), $code, $data['lastStep']);

        if ($step !== null) {
            return $this->users->advanceMfaStep($userId, $step);
        }

        $hash = self::hashRecovery($code);
        $index = array_search($hash, $data['recovery'], true);

        if ($index === false) {
            return false;
        }

        $remaining = $data['recovery'];
        unset($remaining[$index]);
        $this->users->updateRecoveryCodes($userId, array_values($remaining));
        $this->audit->record($userId, AuditAction::CodeSecoursUtilise, 'user', $userId, AuditResultat::Succes, [
            'secours_restants' => count($remaining),
        ]);

        return true;
    }

    public static function hashRecovery(string $code): string
    {
        return hash('sha256', strtoupper((string) preg_replace('/[\s-]/', '', $code)));
    }
}
