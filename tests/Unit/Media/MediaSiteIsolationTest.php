<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use App\Core\Application;
use App\Core\Database;
use App\Modules\Media\Media;
use App\Modules\Media\MediaRepository;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Dédoublonnage des images par site : envoyer une image déjà présente pour un autre site ne doit jamais
 * renvoyer la fiche de cet autre site (son texte alternatif), et le site qui envoie doit obtenir sa propre fiche.
 *
 * Test d'intégration sur la base locale, dans une transaction annulée à la fin. Ignoré si la base n'est pas joignable.
 */
final class MediaSiteIsolationTest extends TestCase
{
    private Database $db;
    private MediaRepository $media;
    private string $siteA;
    private string $siteB;
    private string $hash;

    protected function setUp(): void
    {
        try {
            $app = Application::boot(dirname(__DIR__, 3));
            $this->db = $app->get(Database::class);
            $this->db->pdo()->beginTransaction();
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->media = $app->get(MediaRepository::class);
        $this->siteA = $this->createSite('media-a');
        $this->siteB = $this->createSite('media-b');
        $this->hash = hash('sha256', random_bytes(16));
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    #[Test]
    public function uneImageDUnAutreSiteNEstJamaisRenvoyee(): void
    {
        $this->media->create($this->media('A', $this->siteA, 'Texte interne du site A'), null);

        self::assertNull($this->media->findByHashForSite($this->hash, $this->siteB));
        self::assertNull($this->media->findByHashForSite($this->hash, null), 'Une image du site A n\'est pas une image partagée.');
        self::assertSame('Texte interne du site A', $this->media->findByHashForSite($this->hash, $this->siteA)?->alt);
    }

    #[Test]
    public function chaqueSitePeutAvoirSaFichepourLaMemeImage(): void
    {
        $this->media->create($this->media('A', $this->siteA, 'Alt A'), null);
        $this->media->create($this->media('B', $this->siteB, 'Alt B'), null);
        $this->media->create($this->media('partagée', null, 'Alt partagé'), null);

        self::assertSame('Alt B', $this->media->findByHashForSite($this->hash, $this->siteB)?->alt);
        self::assertSame('Alt partagé', $this->media->findByHashForSite($this->hash, null)?->alt);
        self::assertSame(
            3,
            (int) $this->db->fetchValue('SELECT COUNT(*) FROM media WHERE hash = ?', [$this->hash]),
        );
    }

    private function media(string $label, ?string $siteId, string $alt): Media
    {
        return new Media(
            id: Uuid::v7(),
            siteId: $siteId,
            hash: $this->hash,
            mime: 'image/png',
            width: 10,
            height: 10,
            variants: [10],
            lqip: 'data:image/webp;base64,',
            alt: $alt,
            originalName: 'image-' . $label . '.png',
            createdAt: date('Y-m-d H:i:s'),
        );
    }

    private function createSite(string $code): string
    {
        $id = Uuid::v7();
        $this->db->execute(
            'INSERT INTO sites (id, code, nom, domaine, api_key_hash, actif) VALUES (?, ?, ?, ?, ?, 1)',
            [$id, $code . '-' . substr($id, -6), 'Site ' . $code, $code . '.test', hash('sha256', $id)],
        );

        return $id;
    }
}
