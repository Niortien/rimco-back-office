<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Leads\LeadSchema;
use App\Modules\Media\MediaSchema;
use App\Shared\Enums\TypeLead;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    #[Test]
    public function itCleansAndConvertsAValidLead(): void
    {
        $data = $this->validator->validate([
            'type' => 'DEVIS',
            'prenom' => '  Awa ',
            'nom' => 'Koné',
            'telephone' => '+225 07 08 09 10 11',
            'email' => 'Awa.Kone@Example.ci',
            'consentement' => 'true',
            'champ_inconnu' => 'ignoré',
        ], LeadSchema::create());

        self::assertSame(TypeLead::Devis, $data['type']);
        self::assertSame('Awa', $data['prenom']);
        self::assertSame('+2250708091011', $data['telephone']);
        self::assertSame('awa.kone@example.ci', $data['email']);
        self::assertTrue($data['consentement']);
        self::assertNull($data['modele']);
        self::assertArrayNotHasKey('champ_inconnu', $data);
    }

    #[Test]
    public function itReportsEveryInvalidFieldAtOnce(): void
    {
        try {
            $this->validator->validate([
                'type' => 'INCONNU',
                'prenom' => '',
                'telephone' => 'abc',
                'dateSouhaitee' => '2026-02-30',
            ], LeadSchema::create());
            self::fail('Une ValidationException était attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(422, $exception->status);
            self::assertArrayHasKey('type', $exception->errors);
            self::assertArrayHasKey('prenom', $exception->errors);
            self::assertArrayHasKey('nom', $exception->errors);
            self::assertArrayHasKey('telephone', $exception->errors);
            self::assertArrayHasKey('dateSouhaitee', $exception->errors);
        }
    }

    #[Test]
    public function itOnlyAcceptsWhitelistedSortColumns(): void
    {
        $data = $this->validator->validate(['tri' => 'client', 'ordre' => 'asc'], LeadSchema::filters());
        self::assertSame('client', $data['tri']);

        $this->expectException(ValidationException::class);
        $this->validator->validate(['tri' => 'l.nom;DROP TABLE leads'], LeadSchema::filters());
    }

    #[Test]
    public function mediaSiteFilterAcceptsOnlyASiteIdOrTheSharedKeyword(): void
    {
        self::assertSame('partage', $this->validator->validate(['site' => 'partage'], MediaSchema::filters())['site']);
        self::assertSame(
            '0190c2a4-7b1e-7c3d-8f00-123456789abc',
            $this->validator->validate(['site' => '0190c2a4-7b1e-7c3d-8f00-123456789abc'], MediaSchema::filters())['site'],
        );

        $this->expectException(ValidationException::class);
        $this->validator->validate(['site' => '1 OR 1=1'], MediaSchema::filters());
    }

    #[Test]
    public function itCountsLengthInCharactersNotBytes(): void
    {
        $data = $this->validator->validate(['nom' => str_repeat('é', 80)], ['nom' => ['required', 'string', 'max:80']]);

        self::assertSame(str_repeat('é', 80), $data['nom']);
    }

    #[Test]
    public function itValidatesUuids(): void
    {
        $data = $this->validator->validate(
            ['site' => '0190C2A4-7B1E-7C3D-8F00-123456789ABC'],
            ['site' => ['nullable', 'uuid']],
        );

        self::assertSame('0190c2a4-7b1e-7c3d-8f00-123456789abc', $data['site']);

        $this->expectException(ValidationException::class);
        $this->validator->validate(['site' => '42'], ['site' => ['nullable', 'uuid']]);
    }

    #[Test]
    public function itNormalizesDateTimes(): void
    {
        $rules = ['a' => ['nullable', 'datetime'], 'b' => ['nullable', 'datetime'], 'c' => ['nullable', 'datetime']];
        $data = $this->validator->validate(['a' => '2026-11-20T09:30', 'b' => '2026-11-20 09:30:15', 'c' => ''], $rules);

        self::assertSame('2026-11-20 09:30:00', $data['a']);
        self::assertSame('2026-11-20 09:30:15', $data['b']);
        self::assertNull($data['c']);

        foreach (['2026-02-30T10:00', '2026-11-20', '20/11/2026 09:30', '2026-11-20T25:00'] as $invalid) {
            try {
                $this->validator->validate(['a' => $invalid], $rules);
                self::fail('Date refusée attendue : ' . $invalid);
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('a', $exception->errors);
            }
        }
    }
}
