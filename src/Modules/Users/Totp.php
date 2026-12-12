<?php

declare(strict_types=1);

namespace App\Modules\Users;

/**
 * Codes à usage unique basés sur le temps (TOTP, RFC 6238 / HOTP RFC 4226) : SHA-1, 6 chiffres, pas de 30 s.
 * Compatible avec les applications d'authentification courantes. Aucune dépendance externe.
 */
final class Totp
{
    public const int PERIOD = 30;
    public const int DIGITS = 6;
    /** Tolérance d'horloge : le pas précédent et le suivant sont aussi acceptés (± 30 s). */
    public const int WINDOW = 1;
    private const string BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret aléatoire de 160 bits, encodé en base32 (32 caractères). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function currentStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * Vérifie un code. Retourne le pas accepté (à enregistrer), ou null si le code est faux ou déjà utilisé :
     * un pas inférieur ou égal à $lastStep est refusé, pour qu'un code intercepté ne serve pas deux fois.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{' . self::DIGITS . '}$/', $code) !== 1) {
            return null;
        }

        $current = self::currentStep($time);

        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }

            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Lien otpauth:// à saisir (ou scanner) dans l'application d'authentification. */
    public static function uri(string $issuer, string $account, string $secret): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($account),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD,
        );
    }

    /** Secret affiché par groupes de 4 caractères, plus facile à recopier. */
    public static function formatSecret(string $secret): string
    {
        return implode(' ', str_split($secret, 4));
    }

    /**
     * Base32 (RFC 4648) sans remplissage « = ». Les bits sont accumulés dans un entier, 8 à l'entrée, 5 à la sortie.
     */
    public static function base32Encode(string $bytes): string
    {
        $out = '';
        $buffer = 0;
        $bits = 0;

        foreach (str_split($bytes) as $char) {
            $buffer = (($buffer << 8) | ord($char)) & 0xFFFF;
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $out .= self::BASE32[($buffer >> $bits) & 0x1F];
            }
        }

        if ($bits > 0) {
            $out .= self::BASE32[($buffer << (5 - $bits)) & 0x1F];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper((string) preg_replace('/[\s=]/', '', $text));
        $out = '';
        $buffer = 0;
        $bits = 0;

        foreach (str_split($text) as $char) {
            $index = strpos(self::BASE32, $char);

            if ($index === false) {
                throw new \InvalidArgumentException('Secret base32 invalide.');
            }

            $buffer = (($buffer << 5) | $index) & 0xFFFF;
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $out;
    }
}
