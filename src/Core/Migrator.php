<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Applique, dans l'ordre alphabétique, les fichiers SQL de database/migrations
 * qui ne l'ont pas encore été. Une migration appliquée ne se modifie jamais :
 * on en ajoute une nouvelle.
 *
 * Retour arrière : une migration `<nom>.sql` peut avoir un fichier `<nom>.down.sql` qui l'annule.
 * `rollback()` n'annule que la dernière migration appliquée, et refuse s'il n'y a pas de fichier `.down.sql`.
 * MySQL valide chaque CREATE / ALTER / DROP tout de suite : un `.down.sql` doit donc pouvoir s'exécuter
 * sur une migration appliquée en entier.
 */
final class Migrator
{
    public function __construct(
        private readonly Database $database,
        private readonly string $directory,
    ) {}

    /**
     * @return list<string> fichiers appliqués lors de cet appel
     */
    public function migrate(): array
    {
        $this->ensureTable();

        $applied = array_column($this->database->fetchAll('SELECT migration FROM schema_migrations'), 'migration');
        $done = [];

        foreach ($this->upFiles() as $file) {
            $name = basename($file);

            if (in_array($name, $applied, true)) {
                continue;
            }

            foreach ($this->statements((string) file_get_contents($file)) as $statement) {
                $this->database->pdo()->exec($statement);
            }

            $this->database->execute('INSERT INTO schema_migrations (migration) VALUES (?)', [$name]);
            $done[] = $name;
        }

        return $done;
    }

    /**
     * Annule la dernière migration appliquée avec son fichier `.down.sql`.
     *
     * @return string|null migration annulée, ou null si aucune n'est appliquée
     */
    public function rollback(): ?string
    {
        $this->ensureTable();

        $last = $this->database->fetchOne(
            'SELECT migration FROM schema_migrations ORDER BY migration DESC LIMIT 1',
        );

        if ($last === null) {
            return null;
        }

        $name = (string) $last['migration'];
        $down = $this->directory . '/' . self::downName($name);

        if (!is_file($down)) {
            throw new \RuntimeException(sprintf(
                'Retour arrière impossible : « %s » n\'a pas de fichier %s.',
                $name,
                self::downName($name),
            ));
        }

        foreach ($this->statements((string) file_get_contents($down)) as $statement) {
            $this->database->pdo()->exec($statement);
        }

        $this->database->execute('DELETE FROM schema_migrations WHERE migration = ?', [$name]);

        return $name;
    }

    /** Nom du fichier qui annule une migration : `x.sql` → `x.down.sql`. */
    public static function downName(string $migration): string
    {
        return preg_replace('/\.sql$/', '.down.sql', $migration) ?? $migration;
    }

    private function ensureTable(): void
    {
        $this->database->execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                migration VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    /**
     * Fichiers de migration dans l'ordre, sans les fichiers de retour arrière.
     *
     * @return list<string>
     */
    private function upFiles(): array
    {
        $files = array_values(array_filter(
            glob($this->directory . '/*.sql') ?: [],
            static fn(string $file): bool => !str_ends_with($file, '.down.sql'),
        ));
        sort($files);

        return $files;
    }

    /**
     * Découpe un fichier SQL en requêtes (séparateur « ; » en fin de ligne, commentaires « -- » ignorés).
     *
     * @return list<string>
     */
    private function statements(string $sql): array
    {
        $withoutComments = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = preg_split('/;\s*$/m', $withoutComments) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn(string $s): bool => $s !== ''));
    }
}
