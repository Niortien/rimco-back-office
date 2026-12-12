<?php

declare(strict_types=1);

namespace App\Core\Session;

/**
 * Session du back-office, avec des cookies durcis :
 * HttpOnly (illisible en JS), SameSite=Lax, Secure en HTTPS, mode strict
 * (refuse un identifiant inventé) et déconnexion après inactivité.
 */
final class Session
{
    private const string LAST_ACTIVITY = '_last_activity';
    private const string STARTED_AT = '_started_at';
    private const string FLASH = '_flash';

    /** @var array<string, mixed> messages flash de la requête précédente */
    private array $previousFlash = [];

    public function __construct(
        private readonly string $name,
        private readonly int $idleTimeout,
        private readonly int $maxLifetime = 43200,
    ) {}

    public function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name($this->name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $last = $_SESSION[self::LAST_ACTIVITY] ?? null;
        $started = $_SESSION[self::STARTED_AT] ?? null;

        // Expiration après inactivité, ET durée maximale absolue : une session volée ne reste pas utilisable indéfiniment
        // même si quelqu'un s'en sert sans arrêt.
        if ((is_int($last) && $now - $last > $this->idleTimeout) || (is_int($started) && $now - $started > $this->maxLifetime)) {
            $_SESSION = [];
            session_regenerate_id(true);
        }

        $_SESSION[self::LAST_ACTIVITY] = $now;
        $_SESSION[self::STARTED_AT] ??= $now;

        $flash = $_SESSION[self::FLASH] ?? [];
        $this->previousFlash = is_array($flash) ? $flash : [];
        unset($_SESSION[self::FLASH]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /**
     * Message affiché une seule fois, à la page suivante (après une redirection).
     */
    public function flash(string $key, mixed $value): void
    {
        $_SESSION[self::FLASH][$key] = $value;
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        return $this->previousFlash[$key] ?? $default;
    }

    /**
     * Nouvel identifiant de session : obligatoire après la connexion (anti fixation de session).
     */
    public function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION[self::STARTED_AT] = time();
    }

    public function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name() ?: $this->name, '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'],
            ]);
        }

        session_destroy();
    }
}
