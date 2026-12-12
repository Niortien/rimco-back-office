<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Modules\Catalogue\Prix;
use App\Modules\Catalogue\Version;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PrixTest extends TestCase
{
    #[Test]
    public function lePrixAPartirDeEstLePlusBasDesVersionsActives(): void
    {
        $versions = [
            $this->version(31_500_000, true),
            $this->version(18_900_000, false), // masquée : ignorée
            $this->version(null, true),        // sur demande : ignorée
            $this->version(24_900_000, true),
        ];

        self::assertSame(24_900_000, Prix::aPartirDe($versions));
    }

    #[Test]
    public function sansPrixActifCEstPrixSurDemande(): void
    {
        self::assertNull(Prix::aPartirDe([]));
        self::assertNull(Prix::aPartirDe([$this->version(null, true), $this->version(9_900_000, false)]));
    }

    #[Test]
    public function laSaisieDUnPrixToleresEspacesPointsEtDevise(): void
    {
        self::assertSame('12500000', Prix::normaliserSaisie('12 500 000'));
        self::assertSame('12500000', Prix::normaliserSaisie("12\u{00A0}500\u{202F}000 FCFA"));
        self::assertSame('12500000', Prix::normaliserSaisie('12.500.000 f cfa'));
        self::assertSame('12500000', Prix::normaliserSaisie('12500000XOF'));
        self::assertSame('', Prix::normaliserSaisie('  '));
        self::assertNull(Prix::normaliserSaisie(null));
        // Une virgule n'est pas un séparateur de milliers accepté : la validation refusera la valeur.
        self::assertSame('12,5', Prix::normaliserSaisie('12,5'));
    }

    #[Test]
    public function lAffichageEstEnFrancsCfaAvecSeparateurs(): void
    {
        self::assertSame('12 500 000 FCFA', format_prix(12_500_000));
        self::assertSame('0 FCFA', format_prix(0));
        self::assertSame('Prix sur demande', format_prix(null));
    }

    #[Test]
    public function lesEquipementsSontUneLigneParEquipement(): void
    {
        $version = new Version('id', 'modele', 'GT-Line', null, Carburant::Essence, Boite::Automatique, null, null, null, "Climatisation\r\n\n  Caméra de recul  \nToit ouvrant\n", 0, true);

        self::assertSame(['Climatisation', 'Caméra de recul', 'Toit ouvrant'], $version->equipementsListe());
        self::assertSame(['Climatisation', 'Caméra de recul', 'Toit ouvrant'], $version->toPublicArray()['equipements']);
    }

    private function version(?int $prix, bool $actif): Version
    {
        return new Version('id', 'modele', 'Version', $prix, Carburant::Essence, Boite::Manuelle, null, null, null, null, 0, $actif);
    }
}
