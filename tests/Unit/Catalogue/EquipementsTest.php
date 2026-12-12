<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Modules\Catalogue\Equipements;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EquipementsTest extends TestCase
{
    #[Test]
    public function lesCasesCocheesSuiventLOrdreDeLaListeDeBasePuisLesAutres(): void
    {
        $resultat = Equipements::fusionner(['Caméra de recul', 'ABS'], "Mode Sport\n\n  Écran 12,3 pouces  ");

        self::assertSame("ABS\nCaméra de recul\nMode Sport\nÉcran 12,3 pouces", $resultat);
    }

    #[Test]
    public function uneCaseInconnueEstIgnoree(): void
    {
        self::assertSame('ABS', Equipements::fusionner(['ABS', '<script>alert(1)</script>', 42], null));
    }

    #[Test]
    public function lesDoublonsSontSupprimesSansTenirCompteDeLaCasse(): void
    {
        self::assertSame('Caméra de recul', Equipements::fusionner(['Caméra de recul'], "caméra de recul\nCAMÉRA DE RECUL"));
    }

    #[Test]
    public function rienCocheNiSaisiDonneNull(): void
    {
        self::assertNull(Equipements::fusionner(null, null));
        self::assertNull(Equipements::fusionner([], "  \n "));
    }

    #[Test]
    public function uneChaineALaPlaceDesCasesEstTraiteeCommeSaisieLibre(): void
    {
        self::assertSame("Climatisation\nABS", Equipements::fusionner("Climatisation\nABS", null));
    }

    #[Test]
    public function separerRangeLaListeDeBaseDansLesCasesEtLeResteDansAutres(): void
    {
        self::assertSame(
            ['coches' => ['Sièges électriques', 'ABS'], 'autres' => ['Toit ouvrant panoramique']],
            Equipements::separer(['Sièges électriques', 'Toit ouvrant panoramique', 'abs']),
        );
    }

    #[Test]
    public function laListeDeBaseNaPasDeDoublon(): void
    {
        $toutes = Equipements::toutes();

        self::assertSame(count($toutes), count(array_unique(array_map('mb_strtolower', $toutes))));
    }
}
