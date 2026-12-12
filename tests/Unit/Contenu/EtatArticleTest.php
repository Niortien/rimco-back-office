<?php

declare(strict_types=1);

namespace Tests\Unit\Contenu;

use App\Shared\Enums\EtatArticle;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EtatArticleTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-11-16 12:00:00');
    }

    #[Test]
    public function leStatutSuffitPourUnBrouillonOuUnArchive(): void
    {
        self::assertSame(EtatArticle::Brouillon, EtatArticle::of(StatutPublication::Brouillon, '2026-01-01 00:00:00', null, $this->now));
        self::assertSame(EtatArticle::Archive, EtatArticle::of(StatutPublication::Archive, '2026-01-01 00:00:00', null, $this->now));
    }

    #[Test]
    public function unArticlePublieDansLeFuturEstPlanifie(): void
    {
        self::assertSame(EtatArticle::Planifie, EtatArticle::of(StatutPublication::Publie, '2026-11-16 12:00:01', null, $this->now));
        self::assertFalse(EtatArticle::Planifie->isVisible());
        // À la seconde près : publié à 12:00:00, en ligne à 12:00:00
        self::assertSame(EtatArticle::EnLigne, EtatArticle::of(StatutPublication::Publie, '2026-11-16 12:00:00', null, $this->now));
    }

    #[Test]
    public function unArticleDontLaFinEstAtteinteEstExpire(): void
    {
        self::assertSame(EtatArticle::Expire, EtatArticle::of(StatutPublication::Publie, '2026-11-01 00:00:00', '2026-11-16 12:00:00', $this->now));
        self::assertSame(EtatArticle::EnLigne, EtatArticle::of(StatutPublication::Publie, '2026-11-01 00:00:00', '2026-11-16 12:00:01', $this->now));
        self::assertFalse(EtatArticle::Expire->isVisible());
    }

    #[Test]
    public function seulEnLigneEstVisible(): void
    {
        self::assertSame([EtatArticle::EnLigne], array_values(array_filter(EtatArticle::cases(), static fn(EtatArticle $etat): bool => $etat->isVisible())));
        self::assertSame(EtatArticle::EnLigne, EtatArticle::of(StatutPublication::Publie, null, null, $this->now));
    }

    #[Test]
    public function chaqueValeurAUnLibelleFrancais(): void
    {
        self::assertSame('Planifié', EtatArticle::Planifie->label());
        self::assertSame(['Actualité', 'Promotion', 'Événement', 'Conseil'], array_map(static fn(TypeArticle $type): string => $type->label(), TypeArticle::cases()));
    }
}
