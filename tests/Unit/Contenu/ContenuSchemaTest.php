<?php

declare(strict_types=1);

namespace Tests\Unit\Contenu;

use App\Core\Http\ValidationException;
use App\Core\Validation\Validator;
use App\Modules\Contenu\ArticleRepository;
use App\Modules\Contenu\ContenuSchema;
use App\Modules\Contenu\Markdown;
use App\Modules\Contenu\PageRepository;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\TypeArticle;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContenuSchemaTest extends TestCase
{
    private const string SITE = '01a1e4d4-8621-7ceb-be8d-21e34be20ab6';

    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    #[Test]
    public function unArticleValideEstNettoyeEtConverti(): void
    {
        $data = $this->validator->validate([
            'site' => strtoupper(self::SITE),
            'type' => 'PROMOTION',
            'titre' => '  Offre de fin d\'année ',
            'slug' => '',
            'publieLe' => '2026-12-01T08:30',
            'finLe' => '2026-12-31 23:59:59',
            'champ_inconnu' => 'ignoré',
        ], ContenuSchema::article());

        self::assertSame(self::SITE, $data['site']);
        self::assertSame(TypeArticle::Promotion, $data['type']);
        self::assertSame('Offre de fin d\'année', $data['titre']);
        self::assertNull($data['slug']);
        self::assertSame('2026-12-01 08:30:00', $data['publieLe']);
        self::assertSame('2026-12-31 23:59:59', $data['finLe']);
        self::assertArrayNotHasKey('champ_inconnu', $data);
    }

    #[Test]
    public function unArticleInvalideSignaleChaqueChamp(): void
    {
        try {
            $this->validator->validate([
                'site' => 'pas-un-uuid',
                'type' => 'PUBLICITE',
                'titre' => '',
                'slug' => 'Pas Un Slug',
                'publieLe' => '2026-02-30T10:00',
                'corps' => str_repeat('a', Markdown::MAX_LENGTH + 1),
                'modele' => '123',
            ], ContenuSchema::article());
            self::fail('Validation attendue.');
        } catch (ValidationException $exception) {
            self::assertSame(['site', 'type', 'titre', 'slug', 'corps', 'publieLe', 'modele'], array_keys($exception->errors));
        }
    }

    #[Test]
    public function unePageAccepteSonReferencementDansLesLimites(): void
    {
        $data = $this->validator->validate([
            'site' => self::SITE,
            'titre' => 'À propos',
            'slug' => 'a-propos',
            'seoTitre' => str_repeat('a', 70),
            'metaDescription' => str_repeat('b', 160),
            'ordre' => '20',
        ], ContenuSchema::page());

        self::assertSame(20, $data['ordre']);

        $this->expectException(ValidationException::class);
        $this->validator->validate(['site' => self::SITE, 'titre' => 'X', 'metaDescription' => str_repeat('b', 161)], ContenuSchema::page());
    }

    #[Test]
    public function lesFiltresNAcceptentQueLesColonnesDeLaListeBlanche(): void
    {
        $data = $this->validator->validate(['tri' => 'publieLe', 'ordre' => 'asc', 'statut' => 'PUBLIE'], ContenuSchema::articleFilters());
        self::assertSame(StatutPublication::Publie, $data['statut']);
        self::assertSame(['titre', 'site', 'type', 'statut', 'publieLe', 'updatedAt'], array_keys(ArticleRepository::ORDER_COLUMNS));
        self::assertSame(['titre', 'site', 'slug', 'statut', 'ordre', 'updatedAt'], array_keys(PageRepository::ORDER_COLUMNS));

        $this->expectException(ValidationException::class);
        $this->validator->validate(['tri' => 'a.titre; DROP TABLE articles'], ContenuSchema::articleFilters());
    }

    #[Test]
    public function lApiLimiteLeTypeEtLaTailleDesPages(): void
    {
        $data = $this->validator->validate(['type' => 'EVENEMENT', 'page' => '2', 'limit' => '50'], ContenuSchema::apiArticles());
        self::assertSame(TypeArticle::Evenement, $data['type']);
        self::assertSame(2, $data['page']);

        foreach ([['limit' => '51'], ['page' => '0'], ['type' => 'BROUILLON']] as $invalid) {
            try {
                $this->validator->validate($invalid, ContenuSchema::apiArticles());
                self::fail('Validation attendue pour ' . json_encode($invalid));
            } catch (ValidationException $exception) {
                self::assertCount(1, $exception->errors);
            }
        }
    }
}
