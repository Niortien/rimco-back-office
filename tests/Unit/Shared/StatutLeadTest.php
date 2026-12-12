<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\Enums\StatutLead;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StatutLeadTest extends TestCase
{
    #[Test]
    public function aNewLeadMustBeContactedBeforeBeingWon(): void
    {
        self::assertTrue(StatutLead::Nouveau->canMoveTo(StatutLead::Contacte));
        self::assertFalse(StatutLead::Nouveau->canMoveTo(StatutLead::Gagne));
    }

    #[Test]
    public function aWonLeadIsClosedForGood(): void
    {
        self::assertTrue(StatutLead::Gagne->isClosed());
        self::assertSame([], StatutLead::Gagne->nextAllowed());
    }

    #[Test]
    public function aLostLeadCanBeReopened(): void
    {
        self::assertTrue(StatutLead::Perdu->canMoveTo(StatutLead::Contacte));
    }
}
