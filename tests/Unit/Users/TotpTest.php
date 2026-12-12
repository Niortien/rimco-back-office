<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use App\Modules\Users\Totp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TOTP : vecteurs officiels de la RFC 6238 (annexe B, SHA-1, secret ASCII « 12345678901234567890 »).
 */
final class TotpTest extends TestCase
{
    private const string RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    #[Test]
    public function respecteLesVecteursDeLaRfc6238(): void
    {
        // Les vecteurs ont 8 chiffres : nos codes en ont 6, ce sont les 6 derniers.
        $vectors = [59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037'];

        foreach ($vectors as $time => $code) {
            self::assertSame(substr($code, -6), Totp::code(self::RFC_SECRET, Totp::currentStep($time)), (string) $time);
        }
    }

    #[Test]
    public function base32AllerRetour(): void
    {
        self::assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
        self::assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));

        $secret = Totp::generateSecret();
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        self::assertSame(20, strlen(Totp::base32Decode($secret)));
    }

    #[Test]
    public function accepteUnPasDEcartEtRefuseAuDela(): void
    {
        $time = 1_700_000_000;
        $step = Totp::currentStep($time);

        self::assertSame($step, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step), null, $time));
        self::assertSame($step - 1, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step - 1), null, $time));
        self::assertSame($step + 1, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step + 1), null, $time));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step - 2), null, $time));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step + 2), null, $time));
    }

    #[Test]
    public function unCodeDejaUtiliseEstRefuse(): void
    {
        $time = 1_700_000_000;
        $step = Totp::currentStep($time);
        $code = Totp::code(self::RFC_SECRET, $step);

        self::assertNull(Totp::verify(self::RFC_SECRET, $code, $step, $time));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step - 1), $step, $time));
    }

    #[Test]
    public function refuseLesFormatsInvalides(): void
    {
        foreach (['', '12345', '1234567', 'abcdef', '12 34 5a'] as $code) {
            self::assertNull(Totp::verify(self::RFC_SECRET, $code), $code);
        }

        $time = 1_700_000_000;
        $code = Totp::code(self::RFC_SECRET, Totp::currentStep($time));
        self::assertNotNull(Totp::verify(self::RFC_SECRET, substr($code, 0, 3) . ' ' . substr($code, 3), null, $time));
    }

    #[Test]
    public function lienOtpauth(): void
    {
        $uri = Totp::uri('RIMCO Back-office', 'a@b.ci', self::RFC_SECRET);

        self::assertStringStartsWith('otpauth://totp/RIMCO%20Back-office:a%40b.ci?secret=' . self::RFC_SECRET, $uri);
        self::assertStringContainsString('digits=6', $uri);
    }
}
