<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogue;

use App\Core\Application;
use App\Core\Database;
use App\Core\Http\HttpException;
use App\Modules\Catalogue\CatalogueApiService;
use App\Modules\Sites\Site;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * API du catalogue : un site ne voit que les marques ACTIVES qui lui sont liées, les modèles PUBLIÉS
 * et les versions ACTIVES. Tout le reste répond 404.
 *
 * Test d'intégration sur la base locale : données créées dans une transaction annulée à la fin (rien ne reste en base).
 * Ignoré si la base n'est pas joignable.
 */
final class CatalogueApiSiteIsolationTest extends TestCase
{
    private Database $db;
    private CatalogueApiService $api;
    private Site $siteA;
    private Site $siteB;
    private Site $groupe;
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

        $this->api = $app->get(CatalogueApiService::class);
        $this->suffix = substr(Uuid::v7(), -8);
        $this->siteA = $this->createSite('iso-a');
        $this->siteB = $this->createSite('iso-b');
        $this->groupe = $this->createSite('iso-groupe');

        // Marque A (site A + groupe) : 1 modèle publié (3 versions dont 1 masquée), 1 brouillon, 1 archivé.
        $marqueA = $this->createMarque('alpha', true, [$this->siteA, $this->groupe]);
        $publie = $this->createModele($marqueA, 'publie', 'PUBLIE', 'SUV');
        $this->createVersion($publie, 'Base', 15_000_000, true);
        $this->createVersion($publie, 'Promo cachée', 9_000_000, false);
        $this->createVersion($publie, 'Haut de gamme', 21_000_000, true);
        $this->createModele($marqueA, 'brouillon', 'BROUILLON', 'SUV');
        $this->createModele($marqueA, 'archive', 'ARCHIVE', 'SUV');
        $this->createModele($marqueA, 'pickup', 'PUBLIE', 'PICKUP');

        // Marque B (site B seulement) et marque C désactivée (site A).
        $marqueB = $this->createMarque('bravo', true, [$this->siteB]);
        $this->createModele($marqueB, 'secret', 'PUBLIE', 'SUV');
        $this->createMarque('charlie', false, [$this->siteA]);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function unSiteNeVoitQueSesMarquesActives(): void
    {
        self::assertSame([$this->slug('alpha')], array_column($this->api->marques($this->siteA), 'slug'));
        self::assertSame([$this->slug('bravo')], array_column($this->api->marques($this->siteB), 'slug'));
        self::assertSame([$this->slug('alpha')], array_column($this->api->marques($this->groupe), 'slug'));

        // nombreModeles : modèles publiés seulement (pas le brouillon ni l'archivé)
        self::assertSame(2, $this->api->marques($this->siteA)[0]['nombreModeles']);
    }

    #[Test]
    public function lesModelesDUneMarqueDUnAutreSiteSontIntrouvables(): void
    {
        $this->assertNotFound(fn() => $this->api->modeles($this->siteA, $this->slug('bravo'), []));
        $this->assertNotFound(fn() => $this->api->modele($this->siteA, $this->slug('bravo'), 'secret'));
        $this->assertNotFound(fn() => $this->api->modeles($this->siteB, $this->slug('alpha'), []));
        // Marque désactivée : invisible même pour son site
        $this->assertNotFound(fn() => $this->api->modeles($this->siteA, $this->slug('charlie'), []));
    }

    #[Test]
    public function seulsLesModelesPubliesSontServis(): void
    {
        $result = $this->api->modeles($this->siteA, $this->slug('alpha'), []);

        self::assertSame(['publie', 'pickup'], array_column($result['modeles'], 'slug'));
        self::assertSame($this->slug('alpha'), $result['marque']['slug']);
        $this->assertNotFound(fn() => $this->api->modele($this->siteA, $this->slug('alpha'), 'brouillon'));
        $this->assertNotFound(fn() => $this->api->modele($this->siteA, $this->slug('alpha'), 'archive'));

        $suv = $this->api->modeles($this->siteA, $this->slug('alpha'), ['categorie' => 'SUV']);
        self::assertSame(['publie'], array_column($suv['modeles'], 'slug'));
    }

    #[Test]
    public function laFicheNeContientQueLesVersionsActivesEtLePrixLesIgnoreAussi(): void
    {
        $fiche = $this->api->modele($this->groupe, $this->slug('alpha'), 'publie');

        self::assertSame(['Base', 'Haut de gamme'], array_column($fiche['versions'], 'nom'));
        // 9 000 000 appartient à une version masquée : le prix « à partir de » reste 15 000 000.
        self::assertSame(15_000_000, $fiche['prixAPartirDe']);
        self::assertSame([], $fiche['galerie']);
        self::assertNull($fiche['image']);
    }

    private function assertNotFound(callable $call): void
    {
        try {
            $call();
            self::fail('404 attendue.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status);
        }
    }

    private function slug(string $name): string
    {
        return $name . '-' . $this->suffix;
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

    /**
     * @param list<Site> $sites
     */
    private function createMarque(string $name, bool $actif, array $sites): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO marques (id, slug, nom, actif) VALUES (?, ?, ?, ?)',
            [$id, $this->slug($name), ucfirst($name), $actif],
        );

        foreach ($sites as $site) {
            $this->db->execute('INSERT INTO site_marques (site_id, marque_id) VALUES (?, ?)', [$site->id, $id]);
        }

        return $id;
    }

    private function createModele(string $marqueId, string $slug, string $statut, string $categorie): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO modeles (id, marque_id, slug, nom, categorie, statut, ordre) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $marqueId, $slug, ucfirst($slug), $categorie, $statut, $statut === 'PUBLIE' && $categorie === 'PICKUP' ? 20 : 10],
        );

        return $id;
    }

    private function createVersion(string $modeleId, string $nom, int $prix, bool $actif): void
    {
        $this->db->execute(
            "INSERT INTO versions (id, modele_id, nom, prix, carburant, boite, actif) VALUES (?, ?, ?, ?, 'ESSENCE', 'MANUELLE', ?)",
            [Uuid::v7(), $modeleId, $nom, $prix, $actif],
        );
    }
}
