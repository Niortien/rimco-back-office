<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Identifiants UUID version 7 (RFC 9562).
 *
 * Pourquoi la v7 et pas la v4 : les 48 premiers bits sont l'heure en millisecondes,
 * donc les identifiants se suivent dans le temps. Les index MySQL (InnoDB) restent
 * compacts et les insertions rapides, contrairement aux UUID v4 totalement aléatoires.
 * Stockage : CHAR(36) en ASCII (lisible dans phpMyAdmin, comparaison binaire stricte).
 */
final class Uuid
{
    private const string PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /** Expression utilisable dans une route : '/leads/{id:' . Uuid::ROUTE . '}' */
    public const string ROUTE = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public static function v7(): string
    {
        $milliseconds = (int) floor(microtime(true) * 1000);

        // 6 octets d'horodatage (big-endian) + 10 octets aléatoires
        $bytes = substr(pack('J', $milliseconds), 2, 6) . random_bytes(10);

        // Version 7 dans les 4 bits hauts de l'octet 6, variante RFC (10xx) dans l'octet 8
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
