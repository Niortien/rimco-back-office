<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Fragment d'adresse lisible (« slug ») : « Haval H6 Hybride » → « haval-h6-hybride ».
 * Utilisé par les sites dans leurs URL (/kia/sportage) : minuscules ASCII, chiffres et tirets.
 *
 * Translittération par table (et non iconv) : sous Windows, iconv « //TRANSLIT » écrit « C^ote » pour « Côte »,
 * et l'extension intl n'est pas garantie sur les serveurs.
 */
final class Slug
{
    /** Format accepté (validation des slugs saisis à la main). */
    public const string PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Expression utilisable dans une route : '/marques/{marque:' . Slug::ROUTE . '}' */
    public const string ROUTE = '[a-z0-9-]{1,80}';

    private const array TRANSLITERATION = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
    ];

    public static function from(string $text, int $maxLength = 80): string
    {
        $ascii = strtr(mb_strtolower($text), self::TRANSLITERATION);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');

        return rtrim(substr($slug, 0, $maxLength), '-');
    }
}
