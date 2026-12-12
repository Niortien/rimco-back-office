<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Applique, dans l'ordre alphabétique, les fichiers SQL de database/migrations
 * qui ne l'ont pas encore été. Une migration appliquée ne se modifie jamais :
 * on en ajoute une nouvelle.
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
        $this->database->execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                migration VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        $applied = array_column($this->database->fetchAll('SELECT migration FROM schema_migrations'), 'migration');
        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files);

        $done = [];

        foreach ($files as $file) {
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
