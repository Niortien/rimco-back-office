<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Catalogue\CatalogueSchema;
use App\Modules\Catalogue\ModeleRepository;
use App\Modules\Catalogue\Prix;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\StatutPublication;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogueSchemaTest extends TestCase
{
    private const string UUID_A = '01a1e4d4-8621-7ceb-be8d-21e34be20ab6';
    private const string UUID_B = '01a1e4d4-88a7-7671-babf-35c640a5a47c';

    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    #[Test]
    public function uneVersionValideEstNettoyeeEtConvertie(): void
    {
        $data = $this->validator->validate([
            'nom' => '  1.6 T-GDI GT-Line ',
            'prix' => Prix::normaliserSaisie('24 900 000 FCFA'),
            'carburant' => 'HYBRIDE',
            'boite' => 'AUTOMATIQUE',
            'puissanceCh' => '230',
            'places' => '5',
            'actif' => '1',
        ], CatalogueSchema::version());

        self::assertSame('1.6 T-GDI GT-Line', $data['nom']);
        self::assertSame(24_900_000, $data['prix']);
        self::assertSame(Carburant::Hybride, $data['carburant']);
        self::assertSame(Boite::Automatique, $data['boite']);
        self::assertSame(230, $data['puissanceCh']);
        self::assertTrue($data['actif']);
    }

    #[Test]
    public function unPrixVideSignifiePrixSurDemande(): void
    {
        $data = $this->validator->validate(
            ['nom' => 'Édition limitée', 'prix' => Prix::normaliserSaisie(''), 'carburant' => 'DIESEL', 'boite' => 'MANUELLE'],
            CatalogueSchema::version(),
        );

        self::assertNull($data['prix']);
    }

    #[Test]
    public function unPrixNegatifOuEnLettresEstRefuse(): void
    {
        foreach (['-5', 'douze millions', '12,5'] as $prix) {
            try {
                $this->validator->validate(
                    ['nom' => 'X', 'prix' => Prix::normaliserSaisie($prix), 'carburant' => 'DIESEL', 'boite' => 'MANUELLE'],
                    CatalogueSchema::version(),
                );
                self::fail('Prix accepté à tort : ' . $prix);
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('prix', $exception->errors);
            }
        }
    }

    #[Test]
    public function lesBornesNumeriquesParlentDeValeurEtNonDeCaracteres(): void
    {
        try {
            $this->validator->validate(
                ['nom' => 'X', 'carburant' => 'DIESEL', 'boite' => 'MANUELLE', 'places' => '0'],
                CatalogueSchema::version(),
            );
            self::fail('Zéro place accepté.');
        } catch (ValidationException $exception) {
            self::assertSame('1 minimum.', $exception->errors['places']);
        }
    }

    #[Test]
    public function unCarburantInconnuEstRefuse(): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['nom' => 'X', 'carburant' => 'KEROSENE', 'boite' => 'MANUELLE'], CatalogueSchema::version());
    }

    #[Test]
    public function unModeleExigeMarqueNomEtCategorie(): void
    {
        try {
            $this->validator->validate(['accroche' => 'Sans nom'], CatalogueSchema::modele());
            self::fail('Modèle incomplet accepté.');
        } catch (ValidationException $exception) {
            self::assertSame(['marque', 'nom', 'categorie'], array_keys($exception->errors));
        }

        $data = $this->validator->validate(
            ['marque' => strtoupper(self::UUID_A), 'nom' => 'Sportage', 'categorie' => 'SUV', 'slug' => 'sportage'],
            CatalogueSchema::modele(),
        );
        self::assertSame(self::UUID_A, $data['marque']);
        self::assertSame(CategorieVehicule::Suv, $data['categorie']);
    }

    #[Test]
    public function unSlugMalFormeEstRefuse(): void
    {
        foreach (['Sportage', 'kia sportage', '-kia', 'kia--sportage', 'kia/../h6'] as $slug) {
            try {
                $this->validator->validate(['nom' => 'Kia', 'slug' => $slug], CatalogueSchema::marque());
                self::fail('Slug accepté à tort : ' . $slug);
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('slug', $exception->errors);
            }
        }
    }

    #[Test]
    public function lesSitesDUneMarqueSontUneListeDIdentifiantsDedoublonnee(): void
    {
        $data = $this->validator->validate(
            ['nom' => 'Kia', 'sites' => [self::UUID_A, strtoupper(self::UUID_A), self::UUID_B]],
            CatalogueSchema::marque(),
        );
        self::assertSame([self::UUID_A, self::UUID_B], $data['sites']);

        $empty = $this->validator->validate(['nom' => 'Kia'], CatalogueSchema::marque());
        self::assertNull($empty['sites']);

        foreach ([['pas-un-uuid'], 'chaine', ['a' => self::UUID_A]] as $invalid) {
            try {
                $this->validator->validate(['nom' => 'Kia', 'sites' => $invalid], CatalogueSchema::marque());
                self::fail('Liste de sites invalide acceptée.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('sites', $exception->errors);
            }
        }
    }

    #[Test]
    public function lesFiltresNAcceptentQueLesColonnesDeLaListeBlanche(): void
    {
        $data = $this->validator->validate(
            ['statut' => 'PUBLIE', 'categorie' => 'PICKUP', 'tri' => 'prix', 'ordre' => 'desc'],
            CatalogueSchema::filters(),
        );
        self::assertSame(StatutPublication::Publie, $data['statut']);
        self::assertSame(CategorieVehicule::Pickup, $data['categorie']);
        self::assertArrayHasKey('prix', ModeleRepository::ORDER_COLUMNS);

        $this->expectException(ValidationException::class);
        $this->validator->validate(['tri' => 'mo.nom; DROP TABLE modeles'], CatalogueSchema::filters());
    }
}
