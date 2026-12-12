<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    #[Test]
    public function itGeneratesValidVersion7Uuids(): void
    {
        $uuid = Uuid::v7();

        self::assertTrue(Uuid::isValid($uuid));
        self::assertSame('7', $uuid[14], 'Le 13e chiffre hexadécimal doit indiquer la version 7.');
        self::assertContains($uuid[19], ['8', '9', 'a', 'b'], 'La variante doit être celle de la RFC 9562.');
    }

    #[Test]
    public function itProducesTimeOrderedIdentifiers(): void
    {
        $first = Uuid::v7();
        usleep(2000);
        $second = Uuid::v7();

        self::assertLessThan(0, strcmp($first, $second), 'Un UUID plus récent doit être trié après le précédent.');
    }

    #[Test]
    public function itRejectsInvalidValues(): void
    {
        self::assertFalse(Uuid::isValid('42'));
        self::assertFalse(Uuid::isValid('0190c2a4-7b1e-7c3d-8f00-123456789abz'));
    }
}
