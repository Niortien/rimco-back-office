<?php

declare(strict_types=1);

namespace App\Modules\Leads;

/**
 * Numéros de téléphone : forme enregistrée et variantes comparées pour repérer un doublon.
 * « 07 07 12 34 56 », « 0707123456 » et « +225 07 07 12 34 56 » désignent le même numéro ivoirien.
 */
final class Telephone
{
    private const string INDICATIF_CI = '225';

    /** Garde les chiffres (et le « + » initial) : « 07 07-12.34 56 » → « 0707123456 ». */
    public static function normalize(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return str_starts_with(trim($value), '+') ? '+' . $digits : $digits;
    }

    /**
     * @return list<string> formes enregistrables d'un même numéro (avec et sans indicatif +225)
     */
    public static function variants(string $value): array
    {
        $normalized = self::normalize($value);
        $digits = ltrim($normalized, '+');

        if (str_starts_with($digits, self::INDICATIF_CI) && strlen($digits) === 13) {
            $local = substr($digits, 3);

            return [$local, '+' . $digits, $digits];
        }

        if (strlen($digits) === 10) {
            return [$digits, '+' . self::INDICATIF_CI . $digits, self::INDICATIF_CI . $digits];
        }

        return [$normalized];
    }
}
