<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Crypto;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoTest extends TestCase
{
    #[Test]
    public function chiffreEtDechiffreUneValeur(): void
    {
        $crypto = new Crypto(Crypto::generateKey());
        $stored = $crypto->encrypt('JBSWY3DPEHPK3PXP');

        self::assertStringStartsWith('v1:', $stored);
        self::assertStringNotContainsString('JBSWY3DPEHPK3PXP', $stored);
        self::assertSame('JBSWY3DPEHPK3PXP', $crypto->decrypt($stored));
    }

    #[Test]
    public function deuxChiffrementsDuMemeTexteDiffèrent(): void
    {
        $crypto = new Crypto(Crypto::generateKey());

        self::assertNotSame($crypto->encrypt('x'), $crypto->encrypt('x'));
    }

    #[Test]
    public function uneAutreCleNePeutPasDechiffrer(): void
    {
        $stored = (new Crypto(Crypto::generateKey()))->encrypt('secret');

        $this->expectException(RuntimeException::class);
        (new Crypto(Crypto::generateKey()))->decrypt($stored);
    }

    #[Test]
    public function uneValeurModifieeEstRefusee(): void
    {
        $crypto = new Crypto(Crypto::generateKey());
        $raw = base64_decode(substr($crypto->encrypt('secret'), 3), true);
        self::assertIsString($raw);
        $raw[30] = $raw[30] === 'A' ? 'B' : 'A';

        $this->expectException(RuntimeException::class);
        $crypto->decrypt('v1:' . base64_encode($raw));
    }

    #[Test]
    public function uneCleInvalideEstRefusee(): void
    {
        self::assertNull(Crypto::parseKey(''));
        self::assertNull(Crypto::parseKey('base64:' . base64_encode('trop-court')));
        self::assertNull(Crypto::parseKey('pas-base64'));

        $this->expectException(RuntimeException::class);
        new Crypto('');
    }
}
