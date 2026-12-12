<?php

declare(strict_types=1);

namespace App\Core\Session;

/**
 * Protection CSRF : un jeton secret par session, à renvoyer avec chaque formulaire
 * (champ _csrf) ou chaque appel fetch (header X-CSRF-Token).
 */
final class Csrf
{
    public const string FIELD = '_csrf';
    public const string HEADER = 'X-CSRF-Token';
    private const string SESSION_KEY = '_csrf_token';

    public function __construct(private readonly Session $session) {}

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public function isValid(?string $submitted): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);

        return is_string($expected)
            && is_string($submitted)
            && $submitted !== ''
            && hash_equals($expected, $submitted);
    }
}
