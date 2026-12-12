<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Journal minimal : une ligne JSON par événement dans storage/logs/app-AAAA-MM-JJ.log.
 * Ne jamais y écrire de mot de passe, de clé API ni de donnée client complète.
 */
final class Logger
{
    /** Durée de conservation des journaux : assez pour enquêter sur un incident, pas plus. */
    private const int RETENTION_DAYS = 30;

    public function __construct(private readonly string $directory) {}

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function write(string $level, string $message, array $context): void
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }

        $line = json_encode([
            'time' => gmdate(DATE_ATOM),
            'level' => $level,
            'message' => self::redact($message),
            'context' => self::redactContext($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        $file = $this->directory . '/app-' . gmdate('Y-m-d') . '.log';
        $isNewFile = !is_file($file);

        file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);

        // Une fois par jour (au premier événement), les journaux de plus de RETENTION_DAYS jours sont supprimés.
        if ($isNewFile) {
            $this->purgeOldFiles();
        }
    }

    /**
     * Masque les données personnelles qui peuvent se glisser dans un message d'erreur
     * (ex. MySQL « Duplicate entry 'client@mail.com' ») : e-mails et numéros de téléphone.
     */
    public static function redact(string $text): string
    {
        $text = (string) preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[e-mail masqué]', $text);

        // Suite de 8 chiffres ou plus, éventuellement séparés par des espaces, points ou tirets, avec ou sans « + » :
        // couvre les téléphones (+225 07 00 00 00 00) sans toucher aux dates, heures ni identifiants UUID.
        return (string) preg_replace_callback(
            '/(?<![\w-])\+?\d(?:[ .-]?\d){7,}(?![\w-])/',
            // Une date (2026-11-17) a aussi 8 chiffres : on la garde, elle est utile pour enquêter.
            static fn(array $m): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $m[0]) === 1 ? $m[0] : '[numéro masqué]',
            $text,
        );
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private static function redactContext(array $context): array
    {
        foreach ($context as $key => $value) {
            if (preg_match('/pass|token|secret|key|cookie|authorization/i', $key) === 1) {
                $context[$key] = '[masqué]';
            } elseif (is_string($value)) {
                $context[$key] = self::redact($value);
            } elseif (is_array($value)) {
                /** @var array<string, mixed> $value */
                $context[$key] = self::redactContext($value);
            }
        }

        return $context;
    }

    private function purgeOldFiles(): void
    {
        $limit = time() - self::RETENTION_DAYS * 86400;

        foreach (glob($this->directory . '/app-*.log') ?: [] as $old) {
            if (filemtime($old) < $limit) {
                @unlink($old);
            }
        }
    }
}
