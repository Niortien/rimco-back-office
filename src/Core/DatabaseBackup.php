<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Sauvegarde et restauration de la base MySQL.
 *
 *   - mysqldump en transaction cohérente (--single-transaction : pas de blocage du site pendant la copie) ;
 *   - compression gzip, puis chiffrement AES-256-GCM avec BACKUP_PASSPHRASE (fichier .sql.gz.enc) :
 *     une sauvegarde volée ne révèle pas les données des clients ;
 *   - le mot de passe MySQL passe par un fichier temporaire lisible par le seul propriétaire, jamais par la ligne
 *     de commande (visible par les autres utilisateurs du serveur) ;
 *   - rotation : les 7 dernières sauvegardes quotidiennes, 1 par semaine sur 4 semaines, 1 par mois sur 6 mois.
 *
 * Les fichiers restent sur ce serveur : il faut en plus les copier AILLEURS (voir README, « Sauvegardes »).
 */
final class DatabaseBackup
{
    private const string MAGIC = 'RIMCOBK1';
    private const int PBKDF2_ITERATIONS = 210_000;
    private const string PREFIX = 'backup-';

    /**
     * @param array{host: string, port: int, database: string, username: string, password: string} $db
     */
    public function __construct(
        private readonly array $db,
        private readonly string $directory,
        private readonly string $passphrase,
        private readonly string $mysqldump,
        private readonly string $mysql,
        private readonly bool $production,
    ) {}

    /**
     * @return string chemin du fichier créé
     */
    public function backup(?\DateTimeImmutable $now = null): string
    {
        $encrypt = $this->passphrase !== '';

        if (!$encrypt && $this->production) {
            throw new RuntimeException('BACKUP_PASSPHRASE est obligatoire en production (32 caractères minimum) : une sauvegarde contient les données des clients.');
        }

        if ($encrypt && strlen($this->passphrase) < 32) {
            throw new RuntimeException('BACKUP_PASSPHRASE doit faire au moins 32 caractères.');
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Impossible de créer le dossier des sauvegardes.');
        }

        $stamp = ($now ?? new \DateTimeImmutable())->format('Y-m-d_His');
        $gzFile = $this->directory . '/' . self::PREFIX . $this->db['database'] . '-' . $stamp . '.sql.gz';

        $this->dumpTo($gzFile);

        if (!$encrypt) {
            return $gzFile;
        }

        $encFile = $gzFile . '.enc';
        $this->encryptFile($gzFile, $encFile);
        unlink($gzFile);

        return $encFile;
    }

    /**
     * Restaure une sauvegarde dans la base $target (créée si besoin).
     * Pour vérifier une sauvegarde, restaurer dans une base de contrôle, jamais dans la base principale.
     *
     * @return int nombre de tables restaurées
     */
    public function restore(string $file, string $target): int
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $target) !== 1) {
            throw new RuntimeException('Nom de base invalide (lettres, chiffres, _ seulement).');
        }

        if (!is_file($file)) {
            throw new RuntimeException('Fichier de sauvegarde introuvable.');
        }

        $gzFile = $file;
        $temporary = null;

        if (str_ends_with($file, '.enc')) {
            $temporary = tempnam(sys_get_temp_dir(), 'rimco-restore-') ?: throw new RuntimeException('Fichier temporaire impossible.');
            $this->decryptFile($file, $temporary);
            $gzFile = $temporary;
        }

        try {
            $pdo = $this->serverConnection();
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $target . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

            $this->withCredentialsFile(function (string $credentials) use ($gzFile, $target): void {
                $this->run([$this->mysql, '--defaults-extra-file=' . $credentials, $target], input: $gzFile);
            });

            $count = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?');
            $count->execute([$target]);

            return (int) $count->fetchColumn();
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * Supprime les sauvegardes au-delà de la politique de conservation.
     *
     * @return list<string> fichiers supprimés
     */
    public function rotate(): array
    {
        $files = glob($this->directory . '/' . self::PREFIX . '*.sql.gz*') ?: [];
        $dated = [];

        foreach ($files as $file) {
            if (preg_match('/(\d{4}-\d{2}-\d{2})_(\d{6})\.sql\.gz(\.enc)?$/', $file, $match) === 1) {
                $dated[$file] = $match[1] . $match[2];
            }
        }

        arsort($dated);
        $keep = [];
        $days = $weeks = $months = [];

        foreach ($dated as $file => $stamp) {
            $date = \DateTimeImmutable::createFromFormat('YmdHis', str_replace('-', '', $stamp)) ?: null;

            if ($date === null) {
                continue;
            }

            $day = $date->format('Y-m-d');
            $week = $date->format('o-W');
            $month = $date->format('Y-m');

            if (!isset($days[$day]) && count($days) < 7) {
                $days[$day] = $keep[$file] = true;
            }

            if (!isset($weeks[$week]) && count($weeks) < 4) {
                $weeks[$week] = $keep[$file] = true;
            }

            if (!isset($months[$month]) && count($months) < 6) {
                $months[$month] = $keep[$file] = true;
            }
        }

        $deleted = [];

        foreach (array_keys($dated) as $file) {
            if (!isset($keep[$file]) && unlink($file)) {
                $deleted[] = basename($file);
            }
        }

        return $deleted;
    }

    private function dumpTo(string $gzFile): void
    {
        $this->withCredentialsFile(function (string $credentials) use ($gzFile): void {
            $this->run([
                $this->mysqldump,
                '--defaults-extra-file=' . $credentials,
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--no-tablespaces',
                '--hex-blob',
                '--default-character-set=utf8mb4',
                $this->db['database'],
            ], output: $gzFile);
        });

        chmod($gzFile, 0600);
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command, ?string $output = null, ?string $input = null): void
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        // Tableau d'arguments : aucun passage par un shell, donc aucune injection possible par un nom de base.
        $process = proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException(sprintf('Impossible de lancer %s (vérifier MYSQLDUMP_PATH / MYSQL_PATH).', basename($command[0])));
        }

        if ($input !== null) {
            $gz = gzopen($input, 'rb') ?: throw new RuntimeException('Sauvegarde illisible.');

            while (!gzeof($gz)) {
                fwrite($pipes[0], (string) gzread($gz, 1 << 20));
            }

            gzclose($gz);
        }

        fclose($pipes[0]);

        if ($output !== null) {
            $gz = gzopen($output, 'wb6') ?: throw new RuntimeException('Écriture de la sauvegarde impossible.');

            while (!feof($pipes[1])) {
                $chunk = fread($pipes[1], 1 << 20);

                if ($chunk !== false && $chunk !== '') {
                    gzwrite($gz, $chunk);
                }
            }

            gzclose($gz);
        } else {
            stream_get_contents($pipes[1]);
        }

        fclose($pipes[1]);
        $errors = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[2]);

        if (proc_close($process) !== 0) {
            if ($output !== null && is_file($output)) {
                unlink($output);
            }

            // Le message de mysqldump ne contient pas le mot de passe (il est dans le fichier temporaire).
            throw new RuntimeException(sprintf('%s a échoué : %s', basename($command[0]), Logger::redact($errors)));
        }
    }

    /**
     * @param callable(string): void $callback reçoit le chemin d'un fichier d'identifiants MySQL temporaire
     */
    private function withCredentialsFile(callable $callback): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rimco-my-') ?: throw new RuntimeException('Fichier temporaire impossible.');
        chmod($file, 0600);

        $escape = static fn(string $value): string => '"' . addcslashes($value, '"\\') . '"';
        file_put_contents($file, implode("\n", [
            '[client]',
            'host=' . $escape($this->db['host']),
            'port=' . $this->db['port'],
            'user=' . $escape($this->db['username']),
            'password=' . $escape($this->db['password']),
            '',
        ]));

        try {
            $callback($file);
        } finally {
            unlink($file);
        }
    }

    private function serverConnection(): PDO
    {
        return new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->db['host'], $this->db['port']),
            $this->db['username'],
            $this->db['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private function encryptFile(string $source, string $destination): void
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) file_get_contents($source), 'aes-256-gcm', $this->key($salt), OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipher === false) {
            throw new RuntimeException('Chiffrement de la sauvegarde impossible.');
        }

        file_put_contents($destination, self::MAGIC . $salt . $iv . $tag . $cipher);
        chmod($destination, 0600);
    }

    private function decryptFile(string $source, string $destination): void
    {
        if ($this->passphrase === '') {
            throw new RuntimeException('BACKUP_PASSPHRASE est nécessaire pour lire une sauvegarde chiffrée.');
        }

        $data = (string) file_get_contents($source);
        $header = strlen(self::MAGIC);

        if (!str_starts_with($data, self::MAGIC) || strlen($data) < $header + 44) {
            throw new RuntimeException('Ce fichier n\'est pas une sauvegarde chiffrée valide.');
        }

        $salt = substr($data, $header, 16);
        $iv = substr($data, $header + 16, 12);
        $tag = substr($data, $header + 28, 16);
        $plain = openssl_decrypt(substr($data, $header + 44), 'aes-256-gcm', $this->key($salt), OPENSSL_RAW_DATA, $iv, $tag);

        if ($plain === false) {
            throw new RuntimeException('Déchiffrement impossible : phrase secrète incorrecte ou fichier abîmé.');
        }

        file_put_contents($destination, $plain);
    }

    private function key(string $salt): string
    {
        return hash_pbkdf2('sha256', $this->passphrase, $salt, self::PBKDF2_ITERATIONS, 32, true);
    }
}
