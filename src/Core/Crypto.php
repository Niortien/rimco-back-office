<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Chiffrement symétrique des petites valeurs secrètes stockées en base (secret MFA, paramètres d'intégration).
 *
 * AES-256-GCM avec la clé APP_KEY (« base64: » + 32 octets aléatoires, voir `php bin/console.php key:generate`).
 * Format stocké : « v1: » + base64(iv 12 octets ‖ tag 16 octets ‖ texte chiffré).
 * Un texte modifié ou une mauvaise clé fait échouer le déchiffrement (le tag GCM le détecte).
 */
final class Crypto
{
    private const string CIPHER = 'aes-256-gcm';
    private const string PREFIX = 'v1:';

    private readonly string $key;

    public function __construct(string $appKey)
    {
        $key = self::parseKey($appKey);

        if ($key === null) {
            throw new RuntimeException('APP_KEY absente ou invalide : générer une clé avec « php bin/console.php key:generate ».');
        }

        $this->key = $key;
    }

    /** Clé de 32 octets lue depuis « base64:… », ou null si le format est mauvais. */
    public static function parseKey(string $appKey): ?string
    {
        if (!str_starts_with($appKey, 'base64:')) {
            return null;
        }

        $raw = base64_decode(substr($appKey, 7), true);

        return is_string($raw) && strlen($raw) === 32 ? $raw : null;
    }

    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(32));
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipher === false) {
            throw new RuntimeException('Chiffrement impossible.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $stored): string
    {
        $data = str_starts_with($stored, self::PREFIX) ? base64_decode(substr($stored, strlen(self::PREFIX)), true) : false;

        if (!is_string($data) || strlen($data) < 28) {
            throw new RuntimeException('Valeur chiffrée illisible.');
        }

        $plain = openssl_decrypt(substr($data, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));

        if ($plain === false) {
            throw new RuntimeException('Déchiffrement refusé : valeur modifiée ou APP_KEY différente.');
        }

        return $plain;
    }
}
