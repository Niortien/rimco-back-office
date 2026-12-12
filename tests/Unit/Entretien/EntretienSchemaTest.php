<?php

declare(strict_types=1);

namespace Tests\Unit\Entretien;

use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Entretien\EntretienSchema;
use App\Modules\Entretien\RendezVousRepository;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeIntervention;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntretienSchemaTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    #[Test]
    public function unRendezVousDuBackOfficeEstNettoyeEtConverti(): void
    {
        $data = $this->validator->validate([
            'site' => '01A1BB91-1AF4-7FC2-BF7E-C1A456DE7238',
            'type' => 'VIDANGE',
            'prenom' => ' Awa ',
            'nom' => 'Koné',
            'telephone' => '+225 07 08 09 10 11',
            'immatriculation' => '1234 ab 01',
            'kilometrage' => '48200',
            'heureSouhaitee' => '09:30',
            'debutConfirme' => '2026-11-18T14:00',
            'dureeMinutes' => '90',
            'montantFacture' => '125 000',
            'transition' => 'TERMINE',
            'inconnu' => 'ignoré',
        ], EntretienSchema::rendezVous());

        self::assertSame('01a1bb91-1af4-7fc2-bf7e-c1a456de7238', $data['site']);
        self::assertSame(TypeIntervention::Vidange, $data['type']);
        self::assertSame('Awa', $data['prenom']);
        self::assertSame('+2250708091011', $data['telephone']);
        self::assertSame(48200, $data['kilometrage']);
        self::assertSame('2026-11-18 14:00:00', $data['debutConfirme']);
        self::assertSame(90, $data['dureeMinutes']);
        self::assertSame(StatutRendezVous::Termine, $data['transition']);
        self::assertArrayNotHasKey('inconnu', $data);
        self::assertSame(125000, EntretienSchema::montant($data['montantFacture']));
        self::assertSame('1234 AB 01', EntretienSchema::immatriculation($data['immatriculation']));
    }

    #[Test]
    public function lesValeursInvalidesSontRefusees(): void
    {
        $errors = $this->errors([
            'site' => 'pas-un-uuid',
            'type' => 'LAVAGE',
            'prenom' => '',
            'nom' => 'Koné',
            'telephone' => 'abc',
            'immatriculation' => '<script>',
            'heureSouhaitee' => '25:00',
            'dureeMinutes' => '17',
            'montantFacture' => '12,5 €',
            'annee' => '1900',
            'transition' => 'PERDU',
        ], EntretienSchema::rendezVous());

        self::assertSame(
            ['site', 'type', 'prenom', 'telephone', 'immatriculation', 'annee', 'heureSouhaitee', 'dureeMinutes', 'montantFacture', 'transition'],
            array_keys($errors),
        );
    }

    #[Test]
    public function lApiExigeUneDateEtLeConsentement(): void
    {
        $errors = $this->errors(['type' => 'REVISION', 'prenom' => 'Awa', 'nom' => 'Koné', 'telephone' => '0708091011'], EntretienSchema::api());

        self::assertSame(['dateSouhaitee', 'consentement'], array_keys($errors));
    }

    #[Test]
    public function lesFiltresNAcceptentQueLaListeBlancheDeTri(): void
    {
        $ok = $this->validator->validate(['tri' => 'immatriculation', 'ordre' => 'asc', 'statut' => 'EN_ATELIER'], EntretienSchema::filters());
        self::assertSame(StatutRendezVous::EnAtelier, $ok['statut']);
        self::assertArrayHasKey('immatriculation', RendezVousRepository::ORDER_COLUMNS);

        self::assertSame(['tri'], array_keys($this->errors(['tri' => 'r.nom; DROP TABLE rendez_vous'], EntretienSchema::filters())));
    }

    #[Test]
    public function montantEtImmatriculationVidesRestentNuls(): void
    {
        self::assertNull(EntretienSchema::montant(null));
        self::assertSame(1250000, EntretienSchema::montant('1.250.000'));
        self::assertNull(EntretienSchema::immatriculation(null));
        self::assertSame('AB-123 CD', EntretienSchema::immatriculation('  ab-123   cd '));
    }

    /**
     * @param array<string, mixed>        $input
     * @param array<string, list<string>> $rules
     *
     * @return array<string, string>
     */
    private function errors(array $input, array $rules): array
    {
        try {
            $this->validator->validate($input, $rules);
        } catch (ValidationException $exception) {
            return $exception->errors;
        }

        self::fail('Erreur de validation attendue.');
    }
}
