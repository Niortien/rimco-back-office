<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Application;
use App\Core\Database;
use App\Core\Migrator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Retour arrière des migrations, sur la base de test (les CREATE / DROP de MySQL ne s'annulent pas par transaction :
 * le test nettoie lui-même ce qu'il crée). Ignoré si la base n'est pas joignable.
 */
final class MigratorRollbackTest extends TestCase
{
    private const string NAME = '9999_12_31_999999_test_rollback.sql';
    private const string TABLE = 'zz_test_rollback';

    private Database $db;
    private string $dir;

    protected function setUp(): void
    {
        try {
            $this->db = Application::boot(dirname(__DIR__, 3))->get(Database::class);
            $this->db->fetchOne('SELECT 1');
        } catch (Throwable $exception) {
            self::markTestSkipped('Base de données locale indisponible : ' . $exception->getMessage());
        }

        $this->dir = sys_get_temp_dir() . '/rimco-migrator-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->cleanDatabase();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->cleanDatabase();
        }

        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    #[Test]
    public function lesFichiersDownNeSontJamaisAppliquesCommeMigrations(): void
    {
        $this->writeMigration(withDown: true);

        $done = (new Migrator($this->db, $this->dir))->migrate();

        self::assertSame([self::NAME], $done);
        self::assertTrue($this->tableExists());
    }

    #[Test]
    public function rollbackAnnuleLaDerniereMigration(): void
    {
        $this->writeMigration(withDown: true);
        $migrator = new Migrator($this->db, $this->dir);
        $migrator->migrate();

        self::assertSame(self::NAME, $migrator->rollback());
        self::assertFalse($this->tableExists());
        self::assertNull($this->db->fetchOne('SELECT migration FROM schema_migrations WHERE migration = ?', [self::NAME]));
    }

    #[Test]
    public function rollbackRefuseSansFichierDown(): void
    {
        $this->writeMigration(withDown: false);
        $migrator = new Migrator($this->db, $this->dir);
        $migrator->migrate();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('9999_12_31_999999_test_rollback.down.sql');
        $migrator->rollback();
    }

    #[Test]
    public function nomDuFichierDeRetourArriere(): void
    {
        self::assertSame('2026_12_12_000001_x.down.sql', Migrator::downName('2026_12_12_000001_x.sql'));
    }

    private function writeMigration(bool $withDown): void
    {
        file_put_contents($this->dir . '/' . self::NAME, 'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;');

        if ($withDown) {
            file_put_contents($this->dir . '/' . Migrator::downName(self::NAME), 'DROP TABLE ' . self::TABLE . ';');
        }
    }

    private function tableExists(): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [self::TABLE],
        ) !== null;
    }

    private function cleanDatabase(): void
    {
        $this->db->pdo()->exec('DROP TABLE IF EXISTS ' . self::TABLE);
        $this->db->pdo()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->execute('DELETE FROM schema_migrations WHERE migration = ?', [self::NAME]);
    }
}
