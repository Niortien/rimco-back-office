<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Modules\Catalogue\Galerie;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;
use App\Shared\Slug;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogueEnumsTest extends TestCase
{
    #[Test]
    public function chaqueValeurAUnLibelleFrancais(): void
    {
        foreach ([...CategorieVehicule::cases(), ...StatutPublication::cases(), ...Carburant::cases(), ...Boite::cases()] as $case) {
            self::assertNotSame('', $case->label());
        }

        self::assertSame('Pick-up', CategorieVehicule::Pickup->label());
        self::assertSame('Électrique', Carburant::Electrique->label());
        self::assertSame('Publié', StatutPublication::Publie->label());
    }

    #[Test]
    public function unBrouillonSePublieEtUnPublieSArchive(): void
    {
        self::assertTrue(StatutPublication::Brouillon->canMoveTo(StatutPublication::Publie));
        self::assertTrue(StatutPublication::Publie->canMoveTo(StatutPublication::Archive));
        self::assertTrue(StatutPublication::Publie->canMoveTo(StatutPublication::Brouillon));
        self::assertFalse(StatutPublication::Publie->canMoveTo(StatutPublication::Publie));
    }

    #[Test]
    public function unArchiveRepasseParLeBrouillonAvantDEtreRepublie(): void
    {
        self::assertSame([StatutPublication::Brouillon], StatutPublication::Archive->nextAllowed());
        self::assertFalse(StatutPublication::Archive->canMoveTo(StatutPublication::Publie));
    }

    #[Test]
    public function seulUnBrouillonSeSupprime(): void
    {
        self::assertTrue(StatutPublication::Brouillon->canBeDeleted());
        self::assertFalse(StatutPublication::Publie->canBeDeleted());
        self::assertFalse(StatutPublication::Archive->canBeDeleted());
    }

    #[Test]
    public function leSlugEstDeduitDuNomSansAccentNiEspace(): void
    {
        self::assertSame('haval-h6-hybride', Slug::from('Haval H6 Hybride'));
        self::assertSame('cote-d-ivoire-edition', Slug::from("  Côte d'Ivoire — Édition  "));
        self::assertSame('k2700', Slug::from('K2700'));
        self::assertSame('', Slug::from('!!!'));
        self::assertSame(1, preg_match(Slug::PATTERN, Slug::from('Œuvre & Ça')));
        self::assertSame('abc', Slug::from('abc-def', 4), 'Coupé sans tiret final.');
    }

    #[Test]
    public function uneImageDeLaGalerieMonteOuDescendDUnRang(): void
    {
        $ids = ['a', 'b', 'c'];

        self::assertSame(['a', 'c', 'b'], Galerie::deplacer($ids, 'c', 'haut'));
        self::assertSame(['b', 'a', 'c'], Galerie::deplacer($ids, 'a', 'bas'));
        self::assertSame($ids, Galerie::deplacer($ids, 'a', 'haut'), 'Déjà en tête : inchangé.');
        self::assertSame($ids, Galerie::deplacer($ids, 'c', 'bas'), 'Déjà en fin : inchangé.');
        self::assertNull(Galerie::deplacer($ids, 'z', 'haut'));
    }
}
