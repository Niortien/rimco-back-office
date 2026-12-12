<?php

declare(strict_types=1);

namespace Tests\Unit\Contenu;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Core\Http\ValidationException;
use App\Modules\Contenu\ContenuApiService;
use App\Modules\Sites\Site;
use App\Shared\Uuid;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * API du contenu : un site ne voit que SES articles en ligne (publiés, date atteinte, non expirés) et SES pages publiées.
 * Brouillon, archivé, planifié, expiré, contenu d'un autre site : absents des listes et 404 en fiche.
 *
 * Test d'intégration sur la base locale : données créées dans une transaction annulée à la fin (rien ne reste en base).
 * L'instant « maintenant » est fixé (2026-06-15 12:00) : le résultat ne dépend pas de l'horloge.
 * Ignoré si la base n'est pas joignable.
 */
final class ContenuApiSiteIsolationTest extends TestCase
{
    private Database $db;
    private ContenuApiService $api;
    private Site $siteA;
    private Site $siteB;
    private DateTimeImmutable $now;
    private string $suffix;

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->api = $app->get(ContenuApiService::class);
        $this->now = new DateTimeImmutable('2026-06-15 12:00:00');
        $this->suffix = substr(Uuid::v7(), -8);
        $this->siteA = $this->createSite('iso-contenu-a');
        $this->siteB = $this->createSite('iso-contenu-b');

        // Catalogue : marque liée au site A seulement, un modèle publié et un brouillon.
        $marque = Uuid::v7();
        $this->db->execute('INSERT INTO marques (id, slug, nom, actif) VALUES (?, ?, ?, 1)', [$marque, 'iso-' . $this->suffix, 'Iso']);
        $this->db->execute('INSERT INTO site_marques (site_id, marque_id) VALUES (?, ?)', [$this->siteA->id, $marque]);
        $modelePublie = $this->createModele($marque, 'publie', 'PUBLIE');
        $modeleBrouillon = $this->createModele($marque, 'brouillon', 'BROUILLON');

        // Site A
        $this->createArticle($this->siteA, 'ancien', 'ACTUALITE', 'PUBLIE', '2026-05-01 08:00:00', null);
        $this->createArticle($this->siteA, 'promo', 'PROMOTION', 'PUBLIE', '2026-06-10 08:00:00', '2026-06-30 23:59:00', $modelePublie);
        $this->createArticle($this->siteA, 'promo-modele-brouillon', 'PROMOTION', 'PUBLIE', '2026-06-01 08:00:00', null, $modeleBrouillon);
        $this->createArticle($this->siteA, 'brouillon', 'ACTUALITE', 'BROUILLON', '2026-06-01 08:00:00', null);
        $this->createArticle($this->siteA, 'archive', 'ACTUALITE', 'ARCHIVE', '2026-06-01 08:00:00', null);
        $this->createArticle($this->siteA, 'planifie', 'ACTUALITE', 'PUBLIE', '2026-06-15 12:00:01', null);
        $this->createArticle($this->siteA, 'expire', 'EVENEMENT', 'PUBLIE', '2026-06-01 08:00:00', '2026-06-15 12:00:00');
        $this->createPage($this->siteA, 'a-propos', 'PUBLIE', 20);
        $this->createPage($this->siteA, 'services', 'PUBLIE', 10);
        $this->createPage($this->siteA, 'en-cours', 'BROUILLON', 30);
        $this->createPage($this->siteA, 'ancienne', 'ARCHIVE', 40);

        // Site B : un article publié (avec le MÊME modèle, que B n'affiche pas) et une page
        $this->createArticle($this->siteB, 'secret-b', 'PROMOTION', 'PUBLIE', '2026-06-01 08:00:00', null, $modelePublie);
        $this->createPage($this->siteB, 'contact', 'PUBLIE', 10);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function unSiteNeVoitQueSesArticlesEnLigneLesPlusRecentsDAbord(): void
    {
        $result = $this->api->articles($this->siteA, [], $this->now);

        self::assertSame(['promo', 'promo-modele-brouillon', 'ancien'], array_column($result['items'], 'slug'));
        self::assertSame(3, $result['pagination']->total);
        self::assertSame(['secret-b'], array_column($this->api->articles($this->siteB, [], $this->now)['items'], 'slug'));
    }

    #[Test]
    public function leFiltreDeTypeEtLaPaginationFonctionnent(): void
    {
        $promos = $this->api->articles($this->siteA, ['type' => 'PROMOTION', 'limit' => '1', 'page' => '2'], $this->now);

        self::assertSame(['promo-modele-brouillon'], array_column($promos['items'], 'slug'));
        self::assertSame(['page' => 2, 'limit' => 1, 'total' => 2, 'totalPages' => 2], $promos['pagination']->meta());

        $this->expectException(ValidationException::class);
        $this->api->articles($this->siteA, ['limit' => '500'], $this->now);
    }

    #[Test]
    public function brouillonArchivePlanifieExpireEtAutreSiteRepondent404(): void
    {
        foreach (['brouillon', 'archive', 'planifie', 'expire', 'secret-b', 'inconnu'] as $slug) {
            $this->assertNotFound(fn() => $this->api->article($this->siteA, $slug, $this->now), $slug);
        }

        $this->assertNotFound(fn() => $this->api->article($this->siteB, 'promo', $this->now), 'promo vue par B');
        // Une seconde plus tard, l'article planifié est en ligne ; l'expiré ne revient pas.
        self::assertSame('planifie', $this->api->article($this->siteA, 'planifie', $this->now->modify('+1 second'))['slug']);
    }

    #[Test]
    public function laFicheContientLeTexteSourceLeHtmlSurEtLeModeleLie(): void
    {
        $fiche = $this->api->article($this->siteA, 'promo', $this->now);

        self::assertSame("## Offre\n\n**promo** <script>alert(1)</script>", $fiche['corps']);
        self::assertSame("<h2>Offre</h2>\n<p><strong>promo</strong> &lt;script&gt;alert(1)&lt;/script&gt;</p>", $fiche['corpsHtml']);
        self::assertSame('2026-06-10T08:00:00+00:00', $fiche['publieLe']);
        self::assertSame('2026-06-30T23:59:00+00:00', $fiche['finLe']);
        self::assertSame(['slug' => 'publie', 'nom' => 'Publie', 'marque' => ['slug' => 'iso-' . $this->suffix, 'nom' => 'Iso']], $fiche['modele']);
        self::assertNull($fiche['image']);

        // Modèle en brouillon, ou marque non affichée par le site : le lien est simplement absent.
        self::assertNull($this->api->article($this->siteA, 'promo-modele-brouillon', $this->now)['modele']);
        self::assertNull($this->api->article($this->siteB, 'secret-b', $this->now)['modele']);
    }

    #[Test]
    public function seulesLesPagesPublieesDuSiteSontServies(): void
    {
        self::assertSame(['services', 'a-propos'], array_column($this->api->pages($this->siteA), 'slug'));
        self::assertSame(['contact'], array_column($this->api->pages($this->siteB), 'slug'));

        $page = $this->api->page($this->siteA, 'a-propos');
        self::assertSame('Titre a-propos', $page['seoTitre']);
        self::assertSame('<p>Texte de a-propos</p>', $page['corpsHtml']);

        foreach (['en-cours', 'ancienne', 'contact'] as $slug) {
            $this->assertNotFound(fn() => $this->api->page($this->siteA, $slug), $slug);
        }
    }

    private function assertNotFound(callable $call, string $label): void
    {
        try {
            $call();
            self::fail('404 attendue : ' . $label);
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status, $label);
        }
    }

    private function createSite(string $code): Site
    {
        $id = Uuid::v7();
        $code = $code . '-' . $this->suffix;
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$id, $code, 'Site ' . $code, $code . '.test', hash('sha256', $id)],
        );

        return new Site($id, $code, 'Site ' . $code, $code . '.test', true);
    }

    private function createModele(string $marqueId, string $slug, string $statut): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            "INSERT INTO modeles (id, marque_id, slug, nom, categorie, statut) VALUES (?, ?, ?, ?, 'SUV', ?)",
            [$id, $marqueId, $slug, ucfirst($slug), $statut],
        );

        return $id;
    }

    private function createArticle(Site $site, string $slug, string $type, string $statut, ?string $publieLe, ?string $finLe, ?string $modeleId = null): void
    {
        $this->db->execute(
            'INSERT INTO articles (id, site_id, type, titre, slug, corps, statut, publie_le, fin_le, modele_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [Uuid::v7(), $site->id, $type, 'Titre ' . $slug, $slug, "## Offre\n\n**promo** <script>alert(1)</script>", $statut, $publieLe, $finLe, $modeleId],
        );
    }

    private function createPage(Site $site, string $slug, string $statut, int $ordre): void
    {
        $this->db->execute(
            'INSERT INTO pages (id, site_id, slug, titre, corps, statut, ordre) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [Uuid::v7(), $site->id, $slug, 'Titre ' . $slug, 'Texte de ' . $slug, $statut, $ordre],
        );
    }
}
