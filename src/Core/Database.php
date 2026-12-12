<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Accès MySQL via PDO. Toutes les requêtes sont préparées : aucune valeur
 * n'est jamais concaténée dans le SQL. Seuls les Repositories utilisent cette classe.
 * Les identifiants sont des UUID v7 générés en PHP (App\Shared\Uuid) avant l'INSERT.
 */
final class Database
{
    private ?PDO $pdo = null;

    /**
     * @param array{host: string, port: int, database: string, username: string, password: string} $config
     */
    public function __construct(private readonly array $config) {}

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
        );

        $this->pdo = new PDO($dsn, $this->config['username'], $this->config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Vraies requêtes préparées côté serveur, types natifs (int restent des int)
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        return $this->pdo;
    }

    /**
     * @param array<int|string, mixed> $params
     *
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int|string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return array_values($this->run($sql, $params)->fetchAll());
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<int|string, mixed> $params
     *
     * @return int nombre de lignes modifiées
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();

        // Déjà dans une transaction (appel imbriqué, ou test qui annule tout à la fin) : la transaction extérieure
        // décide de valider ou d'annuler. Une exception remonte et annule l'ensemble.
        if ($pdo->inTransaction()) {
            return $callback();
        }

        $pdo->beginTransaction();

        try {
            $result = $callback();
            $pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            self::rollBackIfActive($pdo);

            throw $exception;
        }
    }

    /**
     * Une erreur dans un COMMIT peut déjà avoir fermé la transaction : on n'annule que si elle est encore ouverte.
     */
    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    /**
     * @param array<int|string, mixed> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);

        foreach ($params as $key => $value) {
            $statement->bindValue(
                is_int($key) ? $key + 1 : ':' . ltrim($key, ':'),
                is_bool($value) ? (int) $value : $value,
                match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_int($value), is_bool($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                },
            );
        }

        $statement->execute();

        return $statement;
    }
}
