<?php

declare(strict_types=1);

namespace App\Core\Http;

/**
 * Réponse HTTP immuable.
 *
 * Contrat de l'API (identique au frontend habit) :
 *   succès : { "data": ..., "meta": { page, limit, total, totalPages }, "timestamp": "..." }
 *   erreur : { "statusCode": 422, "message": "...", "error": { "code": "...", "details": {...} }, "timestamp": "..." }
 */
final class Response
{
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {}

    /**
     * @param array<string, mixed> $meta
     */
    public static function json(mixed $data, array $meta = [], int $status = 200): self
    {
        return self::rawJson([
            'data' => $data,
            'meta' => (object) $meta,
            'timestamp' => gmdate(DATE_ATOM),
        ], $status);
    }

    /**
     * @param array<string, mixed>  $details
     * @param array<string, string> $headers
     */
    public static function error(int $status, string $message, string $code, array $details = [], array $headers = []): self
    {
        $response = self::rawJson([
            'statusCode' => $status,
            'message' => $message,
            'error' => ['code' => $code, 'message' => $message, 'details' => (object) $details],
            'timestamp' => gmdate(DATE_ATOM),
        ], $status);

        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * 303 : après un POST, le navigateur recharge la page cible en GET (pattern PRG).
     */
    public static function redirect(string $location, int $status = 303): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function rawJson(array $payload, int $status): self
    {
        return new self(json_encode($payload, self::JSON_FLAGS), $status, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->body, $this->status, [...$this->headers, $name => $value]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        http_response_code($this->status);
        // Ne pas annoncer la version de PHP (aide un attaquant à choisir ses failles). expose_php n'est modifiable que dans php.ini.
        header_remove('X-Powered-By');

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
